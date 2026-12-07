<?php

declare(strict_types=1);

$root = $argv[1] ?? '/var/www/fspbx';
$code = $argv[2] ?? '*66';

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

    $rows = $db->table('v_dialplan_details as dd')
        ->join(
            'v_dialplans as d',
            'd.dialplan_uuid',
            '=',
            'dd.dialplan_uuid'
        )
        ->where(
            'dd.dialplan_detail_type',
            'destination_number'
        )
        ->get([
            'd.dialplan_uuid',
            'd.dialplan_name',
            'd.dialplan_context',
            'd.dialplan_enabled',
            'd.dialplan_continue',
            'dd.dialplan_detail_enabled',
            'dd.dialplan_detail_data'
        ]);


    // Include destination conditions stored directly in XML.
    libxml_use_internal_errors(true);

    $xmlReviews = 0;
    $xmlAdded = 0;

    $dialplans = $db->table('v_dialplans')
        ->whereNotNull('dialplan_xml')
        ->get();

    foreach ($dialplans as $dialplan) {

        $raw = trim((string) $dialplan->dialplan_xml);

        $raw = trim(preg_replace(
            '/<\?xml[^?]*\?>/i',
            '',
            $raw
        ));

        $content = trim(preg_replace(
            '/<!--.*?-->/s',
            '',
            $raw
        ));

        if ($content === '') {
            continue;
        }

        $xml = simplexml_load_string(
            '<dialplan_root>' . $raw . '</dialplan_root>',
            'SimpleXMLElement',
            LIBXML_NONET
        );

        if ($xml === false) {

            echo "REVIEW: Invalid dialplan XML\n";
            echo "  Name: {$dialplan->dialplan_name}\n";
            echo "  Context: {$dialplan->dialplan_context}\n";

            $xmlReviews++;

            libxml_clear_errors();
            continue;
        }

        $conditions = $xml->xpath(
            '//*[@field="destination_number"]'
        ) ?: [];

        foreach ($conditions as $condition) {

            $expression = (string) $condition['expression'];

            $exists = $rows->contains(
                fn ($row) =>
                    $row->dialplan_uuid ===
                        $dialplan->dialplan_uuid
                    && $row->dialplan_detail_data ===
                        $expression
                    && in_array(
                        strtolower(
                            (string) $row->dialplan_detail_enabled
                        ),
                        ['true', '1', 't'],
                        true
                    )
            );

            if ($exists) {
                continue;
            }

            $rows->push((object) [
                'dialplan_uuid' =>
                    $dialplan->dialplan_uuid,
                'dialplan_name' =>
                    $dialplan->dialplan_name,
                'dialplan_context' =>
                    $dialplan->dialplan_context,
                'dialplan_enabled' =>
                    $dialplan->dialplan_enabled,
                'dialplan_continue' =>
                    $dialplan->dialplan_continue,
                'dialplan_detail_enabled' => true,
                'dialplan_detail_data' =>
                    $expression,
            ]);

            $xmlAdded++;
        }
    }

    echo "Additional XML conditions checked: $xmlAdded\n";

    $extensions = $db->table('v_extensions')
        ->pluck('extension')
        ->filter(fn ($n) =>
            preg_match('/^[0-9]{1,12}$/D', (string) $n)
        )
        ->unique()
        ->values()
        ->all();


    // Verify an existing installation before excluding its rule.
    $owned = [];

    $existing = $db->table('v_dialplans')
        ->where('dialplan_name', 'mobile-app-management')
        ->where('dialplan_context', 'global')
        ->whereNull('domain_uuid')
        ->get();

    foreach ($existing as $dialplan) {
        $details = $db->table('v_dialplan_details')
            ->where('dialplan_uuid', $dialplan->dialplan_uuid)
            ->orderBy('dialplan_detail_order')
            ->get();

        $expected = '^\*' . substr($code, 1) . '[0-9]{0,12}$';

        if (
            $details->count() === 2
            && $dialplan->dialplan_number === $code
            && $details[0]->dialplan_detail_tag === 'condition'
            && $details[0]->dialplan_detail_type === 'destination_number'
            && $details[0]->dialplan_detail_data === $expected
            && $details[1]->dialplan_detail_tag === 'action'
            && $details[1]->dialplan_detail_type === 'lua'
            && (
                $details[1]->dialplan_detail_data
                    === 'mobile_app_menu.lua ' . $code
                || (
                    $code === '*66'
                    && $details[1]->dialplan_detail_data
                        === 'mobile_app_menu.lua'
                )
            )
        ) {
            $owned[] = $dialplan->dialplan_uuid;
        }
    }

    if (count($owned) > 1) {
        fwrite(STDERR, "Duplicate module dialplans found.\n");
        exit(11);
    }

    if (count($owned) === 1) {
        echo "Existing mobile app dialplan recognized.\n";
    }

    $numbers = [$code];

    foreach ($extensions as $extension) {
        $numbers[] = $code . $extension;
    }

    // Additional wildcard and extension-length checks.
    for ($length = 1; $length <= 12; $length++) {
        for ($digit = 0; $digit <= 9; $digit++) {
            $numbers[] = $code . str_repeat(
                (string) $digit,
                $length
            );
        }
    }

    $numbers = array_unique($numbers);

    $conflicts = 0;
    $warnings = 0;
    $reviews = $xmlReviews;

    foreach ($rows as $row) {

        if (in_array($row->dialplan_uuid, $owned, true)) {
            continue;
        }


        $pattern = (string) $row->dialplan_detail_data;

        $enabled = in_array(
            strtolower((string) $row->dialplan_enabled),
            ['true', '1', 't'],
            true
        ) && in_array(
            strtolower((string) $row->dialplan_detail_enabled),
            ['true', '1', 't'],
            true
        );

        // Recognize only our known continuing billing rule.
        if (
            $row->dialplan_name === 'CHECK_BILLING_SUSPENSION'
            && $row->dialplan_context === 'global'
            && $row->dialplan_continue === 'true'
            && $pattern === '^(?!933\.?$|911\.?$)'
        ) {
            continue;
        }



        // Recognize the standard FSPBX self-voicemail rule.
        if (
            $row->dialplan_name === 'extension-to-voicemail'
            && $row->dialplan_context === 'global'
            && $pattern === '^${caller_id_number}$'
        ) {

            $native = $db->table('v_dialplans')
                ->where('dialplan_uuid', $row->dialplan_uuid)
                ->whereNull('domain_uuid')
                ->where('dialplan_order', '310')
                ->where('dialplan_continue', 'false')
                ->first();

            $expectedDetails = [
                ['condition', '${user_exists}', '^true$'],
                ['condition', 'username', '^${caller_id_number}$'],
                ['condition', 'destination_number', '^${caller_id_number}$'],
                ['action', 'answer', ''],
                ['action', 'sleep', '1000'],
                ['action', 'set', 'record_append=false'],
                ['action', 'set', 'voicemail_action=check'],
                ['action', 'set', 'voicemail_id=${caller_id_number}'],
                ['action', 'set', 'voicemail_profile=default'],
                ['action', 'lua', 'app.lua voicemail'],
            ];

            $details = $db->table('v_dialplan_details')
                ->where('dialplan_uuid', $row->dialplan_uuid)
                ->orderBy('dialplan_detail_order')
                ->get();

            $actualDetails = [];

            foreach ($details as $detail) {
                if (!in_array(
                    strtolower((string) $detail->dialplan_detail_enabled),
                    ['true', '1', 't'],
                    true
                )) {
                    continue;
                }

                $actualDetails[] = [
                    $detail->dialplan_detail_tag,
                    $detail->dialplan_detail_type,
                    (string) $detail->dialplan_detail_data,
                ];
            }

            if ($native && $actualDetails === $expectedDetails) {
                echo "Standard FSPBX voicemail rule recognized.\n";
                continue;
            }
        }

        // Dynamic expressions cannot generally be evaluated
        // as ordinary regular expressions.
        if (
            str_contains($pattern, '${')
            || str_contains($pattern, '$${')
        ) {

            // These anchored literal prefixes cannot
            // match our star-prefixed feature codes.
            if (
                str_starts_with($pattern, '^dnd\+')
                || str_starts_with($pattern, '^forward\+')
            ) {
                continue;
            }

            echo "REVIEW: Dynamic destination expression\n";
            echo "  Name: {$row->dialplan_name}\n";
            echo "  Context: {$row->dialplan_context}\n";
            echo "  Expression: $pattern\n";

            $reviews++;
            continue;
        }

        $regex = '~' . str_replace('~', '\~', $pattern) . '~';

        if (@preg_match($regex, '') === false) {
            if ($enabled) {
                $reviews++;
                echo "REVIEW: {$row->dialplan_name}\n";
                echo "  Expression: $pattern\n";
            }
            continue;
        }

        foreach ($numbers as $number) {

            if (@preg_match($regex, $number) !== 1) {
                continue;
            }

            // An existing module must be verified separately
            // before it can be excluded as an upgrade.
            if ($enabled) {
                $conflicts++;
                echo "CONFLICT\n";
            } else {
                $warnings++;
                echo "WARNING: Disabled dialplan\n";
            }

            echo "  Name: {$row->dialplan_name}\n";
            echo "  Context: {$row->dialplan_context}\n";
            echo "  UUID: {$row->dialplan_uuid}\n";
            echo "  Expression: $pattern\n";
            echo "  Matched: $number\n\n";

            break;
        }
    }

    echo "\nFeature code: $code\n";
    echo "Numbers checked: " . count($numbers) . "\n";
    echo "Active conflicts: $conflicts\n";
    echo "Disabled conflicts: $warnings\n";
    echo "Expressions requiring review: $reviews\n";

    if ($conflicts > 0) {
        exit(10);
    }

    if ($reviews > 0 || $warnings > 0) {
        exit(11);
    }

    echo "No conflicts detected in tested numbers.\n";
    exit(0);

} catch (Throwable $e) {
    fwrite(STDERR, "Feature code preflight failed.\n");
    exit(2);
}
