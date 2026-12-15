<?php

declare(strict_types=1);

$root = $argv[1] ?? '/var/www/fspbx';
$action = $argv[2] ?? 'status';

if (!in_array($action, ['status', 'enable', 'disable'], true)) {
    fwrite(STDERR, "Invalid activation action.\n");
    exit(1);
}

try {
    chdir($root);

    require $root . '/vendor/autoload.php';

    $app = require $root . '/bootstrap/app.php';

    $app->make(
        Illuminate\Contracts\Console\Kernel::class
    )->bootstrap();

    $db = $app->make('db');

    $db->beginTransaction();

    $rows = $db->table('v_default_settings')
        ->where('default_setting_category', 'mobile_apps')
        ->where('default_setting_subcategory', 'like', 'in_call_menu_%')
        ->lockForUpdate()
        ->get();

    $settings = [];

    foreach ($rows as $row) {
        $key = $row->default_setting_subcategory;

        if (isset($settings[$key])) {
            throw new RuntimeException(
                "Duplicate setting: $key"
            );
        }

        $settings[$key] = (string)
            $row->default_setting_value;
    }

    $dialplans = $db->table('v_dialplans')
        ->where('dialplan_name', 'mobile-app-management')
        ->whereNull('domain_uuid')
        ->where('dialplan_context', 'global')
        ->lockForUpdate()
        ->get();

    if ($dialplans->count() !== 1) {
        throw new RuntimeException(
            'Expected exactly one global mobile app dialplan.'
        );
    }

    $dialplan = $dialplans[0];

    $code = $settings['in_call_menu_feature_code'] ?? '';

    $pin = $settings[
        'in_call_menu_mobile_password_reset'
    ] ?? '';

    $webhook = $settings[
        'in_call_menu_discord_webhook'
    ] ?? '';

    $validSupportEmail = filter_var(
        trim($settings['in_call_menu_request_support_email'] ?? ''),
        FILTER_VALIDATE_EMAIL
    ) !== false;

    $price = $settings[
        'in_call_menu_mobile_monthly_price'
    ] ?? '';

    $validPin =
        preg_match('/^[0-9]{6,20}$/D', $pin)
        && $pin !== '920383';

    $validWebhook = preg_match(
        '~^https://discord\.com/api/webhooks/[0-9]+/[A-Za-z0-9_-]+$~D',
        $webhook
    );

    $validPrice = preg_match(
        '/^[0-9]{1,5}(\.[0-9]{1,2})?$/D',
        $price
    ) && (float) $price <= 10000;

    $validCode =
        preg_match('/^\*[0-9]{2,4}$/D', $code)
        && $dialplan->dialplan_number === $code;

    if ($action === 'status') {

        echo "Feature code: $code\n";

        echo "Global menu: "
            . ($settings['in_call_menu_enabled'] ?? 'missing')
            . PHP_EOL;

        echo "Password reset: "
            . ($settings['in_call_menu_password_reset_enabled'] ?? 'missing')
            . PHP_EOL;

        echo "Subscription requests: "
            . ($settings['in_call_menu_subscription_request_enabled'] ?? 'missing')
            . PHP_EOL;

        echo "Dialplan enabled: "
            . $dialplan->dialplan_enabled . PHP_EOL;

        echo "Authorization PIN: "
            . ($validPin ? 'CONFIGURED' : 'NOT CONFIGURED')
            . PHP_EOL;

        echo "Discord webhook: "
            . ($validWebhook ? 'CONFIGURED' : 'NOT CONFIGURED')
            . PHP_EOL;

        echo "Support email: "
            . ($validSupportEmail ? 'CONFIGURED' : 'NOT CONFIGURED')
            . PHP_EOL;

        echo "Monthly price: "
            . ($validPrice ? '$' . $price : 'NOT CONFIGURED')
            . PHP_EOL;

        $db->rollBack();
        exit(0);
    }

    if ($action === 'enable') {

        if (!$validCode || !$validPin ||
            (!$validWebhook && !$validSupportEmail) || !$validPrice) {

            throw new RuntimeException(
                'Feature code, PIN, request destination or pricing is invalid.'
            );
        }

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
                'Feature code preflight failed.'
            );
        }
    }

    $enabled = $action === 'enable'
        ? 'true'
        : 'false';

    $updated = $db->table('v_default_settings')
        ->where('default_setting_category', 'mobile_apps')
        ->whereIn('default_setting_subcategory', [
            'in_call_menu_enabled',
            'in_call_menu_password_reset_enabled'
        ])
        ->update([
            'default_setting_value' => $enabled,
            'update_date' => now(),
        ]);

    if ($updated !== 2) {
        throw new RuntimeException(
            'Required activation settings are missing.'
        );
    }

    $db->table('v_dialplans')
        ->where('dialplan_uuid', $dialplan->dialplan_uuid)
        ->update([
            'dialplan_enabled' => $enabled,
            'update_date' => now(),
        ]);

    $db->commit();

    echo "Database activation state updated.\n";
    echo "Dialplan cache invalidation required.\n";

} catch (Throwable $e) {

    if (isset($db) && $db->transactionLevel() > 0) {
        $db->rollBack();
    }

    fwrite(STDERR, "Activation operation failed.\n");

    exit(1);
}
