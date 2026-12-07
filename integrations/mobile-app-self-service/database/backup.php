<?php

declare(strict_types=1);

$root = $argv[1] ?? '/var/www/fspbx';

try {
    chdir($root);

    require $root . '/vendor/autoload.php';

    $app = require $root . '/bootstrap/app.php';

    $app->make(
        Illuminate\Contracts\Console\Kernel::class
    )->bootstrap();

    $db = $app->make('db');

    $backup = $db->transaction(function () use ($db) {

        $settings = $db->table('v_default_settings')
            ->where(
                'default_setting_category',
                'mobile_apps'
            )
            ->where(
                'default_setting_subcategory',
                'like',
                'in_call_menu_%'
            )->get();

        $dialplans = $db->table('v_dialplans')
            ->where(
                'dialplan_name',
                'mobile-app-management'
            )->get();

        $uuids = $dialplans
            ->pluck('dialplan_uuid')
            ->all();

        $details = $db->table('v_dialplan_details')
            ->whereIn('dialplan_uuid', $uuids)
            ->get();

        return [
            'format_version' => 1,
            'created_at' => now()->toIso8601String(),
            'settings' => $settings,
            'dialplans' => $dialplans,
            'details' => $details,
        ];
    });

    echo json_encode(
        $backup,
        JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR
    );

} catch (Throwable $e) {
    fwrite(STDERR, "Database backup failed.\n");
    exit(1);
}
