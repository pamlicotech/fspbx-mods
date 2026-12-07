<?php

declare(strict_types=1);

$root = $argv[1] ?? '/var/www/fspbx';
$journalPath = $argv[2] ?? '';
$apply = in_array('--apply', $argv, true);

try {
    if (!$journalPath || !is_file($journalPath)) {
        throw new RuntimeException(
            'Installation journal not found.'
        );
    }

    $journal = json_decode(
        file_get_contents($journalPath),
        true,
        512,
        JSON_THROW_ON_ERROR
    );

    if (
        ($journal['format_version'] ?? null) !== 1
        || ($journal['fspbx_directory'] ?? null)
            !== realpath($root)
    ) {
        throw new RuntimeException(
            'Journal does not match this installation.'
        );
    }

    $created = $journal['created'];

    foreach (['settings', 'dialplans', 'details'] as $key) {
        if (!isset($created[$key]) || !is_array($created[$key])) {
            throw new RuntimeException(
                'Invalid journal structure.'
            );
        }

        foreach ($created[$key] as $uuid) {
            if (!preg_match(
                '/^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}$/iD',
                $uuid
            )) {
                throw new RuntimeException(
                    'Invalid journal UUID.'
                );
            }
        }
    }

    chdir($root);

    require $root . '/vendor/autoload.php';

    $app = require $root . '/bootstrap/app.php';

    $app->make(
        Illuminate\Contracts\Console\Kernel::class
    )->bootstrap();

    $db = $app->make('db');

    $db->beginTransaction();

    $settings = $db->table('v_default_settings')
        ->whereIn('default_setting_uuid', $created['settings'])
        ->lockForUpdate()
        ->get();

    foreach ($settings as $row) {
        if (
            $row->default_setting_category !== 'mobile_apps'
            || !str_starts_with(
                $row->default_setting_subcategory,
                'in_call_menu_'
            )
            || $row->update_date !== null
        ) {
            throw new RuntimeException(
                'Setting changed or ownership mismatch.'
            );
        }
    }

    $dialplans = $db->table('v_dialplans')
        ->whereIn('dialplan_uuid', $created['dialplans'])
        ->lockForUpdate()
        ->get();

    foreach ($dialplans as $row) {
        if (
            $row->dialplan_name !== 'mobile-app-management'
            || $row->domain_uuid !== null
            || $row->dialplan_context !== 'global'
            || $row->dialplan_enabled !== 'false'
            || $row->update_date !== null
        ) {
            throw new RuntimeException(
                'Dialplan changed or ownership mismatch.'
            );
        }

        $detailIds = $db->table('v_dialplan_details')
            ->where('dialplan_uuid', $row->dialplan_uuid)
            ->pluck('dialplan_detail_uuid')
            ->all();

        if (array_diff($detailIds, $created['details'])) {
            throw new RuntimeException(
                'Additional dialplan details detected.'
            );
        }
    }

    $details = $db->table('v_dialplan_details')
        ->whereIn('dialplan_detail_uuid', $created['details'])
        ->lockForUpdate()
        ->get();

    foreach ($details as $row) {
        if (
            !in_array(
                $row->dialplan_uuid,
                $created['dialplans'],
                true
            )
            || $row->update_date !== null
        ) {
            throw new RuntimeException(
                'Dialplan detail changed or ownership mismatch.'
            );
        }
    }

    echo "Settings to remove: " . $settings->count() . PHP_EOL;
    echo "Dialplans to remove: " . $dialplans->count() . PHP_EOL;
    echo "Details to remove: " . $details->count() . PHP_EOL;

    if (!$apply) {
        $db->rollBack();

        echo "DATABASE ROLLBACK DRY RUN COMPLETE\n";
        exit(0);
    }

    $db->table('v_dialplan_details')
        ->whereIn('dialplan_detail_uuid', $created['details'])
        ->delete();

    $db->table('v_dialplans')
        ->whereIn('dialplan_uuid', $created['dialplans'])
        ->delete();

    $db->table('v_default_settings')
        ->whereIn('default_setting_uuid', $created['settings'])
        ->delete();

    $db->commit();

    echo "DATABASE ROLLBACK COMPLETE\n";

} catch (Throwable $e) {

    if (isset($db) && $db->transactionLevel() > 0) {
        $db->rollBack();
    }

    fwrite(STDERR, "Database rollback failed: "
        . $e->getMessage() . PHP_EOL);

    exit(1);
}
