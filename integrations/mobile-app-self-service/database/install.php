<?php

declare(strict_types=1);

$root = $argv[1] ?? '/var/www/fspbx';
$code = $argv[2] ?? '*66';
$apply = in_array('--apply', $argv, true);

if (!preg_match('/^\*[0-9]{2,4}$/D', $code)) {
    fwrite(STDERR, "Invalid feature code.\n");
    exit(2);
}

try {
    chdir($root);

    require $root . '/vendor/autoload.php';

    $app = require $root . '/bootstrap/app.php';

    $app->make(
        Illuminate\Contracts\Console\Kernel::class
    )->bootstrap();

    $db = $app->make('db');

    $settings = json_decode(
        file_get_contents(__DIR__ . '/default-settings.json'),
        true,
        512,
        JSON_THROW_ON_ERROR
    );

    // Require the feature code preflight to pass.
    $checker = dirname(__DIR__)
        . '/scripts/check-feature-code.php';

    passthru(
        escapeshellarg(PHP_BINARY) . ' '
        . escapeshellarg($checker) . ' '
        . escapeshellarg($root) . ' '
        . escapeshellarg($code),
        $result
    );

    if ($result !== 0) {
        throw new RuntimeException(
            'Feature code preflight did not pass.'
        );
    }

    $journalPath = null;

    if ($apply) {
        $journalPath = getenv('FSPBX_INSTALL_JOURNAL');

        if (!$journalPath || !is_dir(dirname($journalPath))) {
            throw new RuntimeException(
                'Installation journal path is required.'
            );
        }

        if (file_exists($journalPath) || is_link($journalPath)) {
            throw new RuntimeException(
                'Installation journal already exists.'
            );
        }
    }

    $db->beginTransaction();

    $createdIds = [
        'settings' => [],
        'dialplans' => [],
        'details' => [],
    ];

    $created = 0;
    $preserved = 0;

    foreach ($settings as $setting) {

        $key = $setting['default_setting_subcategory'];

        $query = $db->table('v_default_settings')
            ->where('default_setting_category', 'mobile_apps')
            ->where('default_setting_subcategory', $key);

        $existing = $query->lockForUpdate()->get();

        if ($existing->count() > 1) {
            throw new RuntimeException(
                "Duplicate setting: $key"
            );
        }

        if ($existing->count() === 1) {

            if (
                $key === 'in_call_menu_feature_code'
                && $existing[0]->default_setting_value !== $code
            ) {
                throw new RuntimeException(
                    'Existing feature code differs. '
                    . 'Automatic code changes are not permitted.'
                );
            }

            echo "PRESERVE: $key\n";

            $preserved++;
            continue;
        }

        if ($key === 'in_call_menu_feature_code') {
            $setting['default_setting_value'] = $code;
        }

        $setting['default_setting_uuid'] =
            (string) Illuminate\Support\Str::uuid();

        $setting['insert_date'] = now();

        $db->table('v_default_settings')
            ->insert($setting);

        $createdIds['settings'][] =
            $setting['default_setting_uuid'];

        echo "CREATE: $key\n";

        $created++;
    }

    $existing = $db->table('v_dialplans')
        ->where('dialplan_name', 'mobile-app-management')
        ->lockForUpdate()
        ->get();

    if ($existing->count() > 1) {
        throw new RuntimeException(
            'Multiple mobile app dialplans found.'
        );
    }

    $pattern = '^\*' . substr($code, 1)
        . '[0-9]{0,12}$';

    $action = 'mobile_app_menu.lua ' . $code;

    if ($existing->count() === 1) {

        $row = $existing[0];

        if (
            $row->domain_uuid !== null
            || $row->dialplan_context !== 'global'
            || $row->dialplan_number !== $code
        ) {
            throw new RuntimeException(
                'Existing dialplan configuration differs.'
            );
        }

        $uuid = $row->dialplan_uuid;

        echo "PRESERVE: Existing dialplan UUID\n";

        // Do not rewrite an existing live dialplan.
        echo "PRESERVE: Existing dialplan and actions\n";

    } else {

        $uuid = (string)
            Illuminate\Support\Str::uuid();

        $xml =
            '<extension name="mobile-app-management"'
            . ' continue="false" uuid="' . $uuid . '">'
            . '<condition field="destination_number"'
            . ' expression="' . $pattern . '">'
            . '<action application="lua"'
            . ' data="' . $action . '"/>'
            . '</condition></extension>';

        $db->table('v_dialplans')->insert([
            'dialplan_uuid' => $uuid,
            'domain_uuid' => null,
            'dialplan_context' => 'global',
            'dialplan_name' => 'mobile-app-management',
            'dialplan_number' => $code,
            'dialplan_continue' => 'false',
            'dialplan_xml' => $xml,
            'dialplan_order' => '40',
            'dialplan_enabled' => 'false',
            'dialplan_description' =>
                'Mobile App Self-Service',
            'insert_date' => now(),
        ]);

        $createdIds['dialplans'][] = $uuid;

        $details = [
            ['condition', 'destination_number', $pattern, 5],
            ['action', 'lua', $action, 10],
        ];

        foreach ($details as [$tag, $type, $data, $order]) {

            $detailUuid =
                (string) Illuminate\Support\Str::uuid();

            $createdIds['details'][] = $detailUuid;

            $db->table('v_dialplan_details')->insert([
                'dialplan_detail_uuid' => $detailUuid,
                'domain_uuid' => null,
                'dialplan_uuid' => $uuid,
                'dialplan_detail_tag' => $tag,
                'dialplan_detail_type' => $type,
                'dialplan_detail_data' => $data,
                'dialplan_detail_group' => '0',
                'dialplan_detail_order' => $order,
                'dialplan_detail_enabled' => true,
                'insert_date' => now(),
            ]);
        }

        echo "CREATE: Global dialplan $code\n";
        echo "New dialplan initially disabled\n";
    }

    echo "\nSettings created: $created\n";
    echo "Settings preserved: $preserved\n";
    echo "Feature code: $code\n";

    if ($apply) {

        $journal = [
            'format_version' => 1,
            'feature_code' => $code,
            'fspbx_directory' => realpath($root),
            'created_at' => now()->toIso8601String(),
            'created' => $createdIds,
        ];

        $previousUmask = umask(0077);

        try {
            $handle = fopen($journalPath, 'x');

            if (!$handle) {
                throw new RuntimeException(
                    'Cannot create installation journal.'
                );
            }

            try {
                $json = json_encode(
                    $journal,
                    JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR
                );

                if (fwrite($handle, $json) !== strlen($json)) {
                    throw new RuntimeException(
                        'Cannot write installation journal.'
                    );
                }

                fflush($handle);

                if (function_exists('fsync')) {
                    fsync($handle);
                }

            } finally {
                fclose($handle);
            }

        } finally {
            umask($previousUmask);
        }

        $db->commit();
        echo "DATABASE INSTALLATION COMPLETE\n";
    } else {
        $db->rollBack();
        echo "DRY RUN COMPLETE - NO CHANGES SAVED\n";
    }

} catch (Throwable $e) {

    if (isset($db) && $db->transactionLevel() > 0) {
        $db->rollBack();
    }

    fwrite(
        STDERR,
        "Installation failed: " . $e->getMessage() . "\n"
    );

    exit(1);
}
