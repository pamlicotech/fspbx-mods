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

    $rows = $db->table('v_default_settings')
        ->where('default_setting_category', 'mobile_apps')
        ->where(
            'default_setting_subcategory',
            'in_call_menu_feature_code'
        )->get();

    if ($rows->count() > 1) {
        throw new RuntimeException(
            'Duplicate feature code settings found.'
        );
    }

    if ($rows->isEmpty()) {
        echo "*66\n";
        exit(0);
    }

    $code = (string) $rows[0]->default_setting_value;

    if (!preg_match('/^\*[0-9]{2,4}$/D', $code)) {
        throw new RuntimeException(
            'Existing feature code is invalid.'
        );
    }

    echo $code . PHP_EOL;

} catch (Throwable $e) {
    fwrite(
        STDERR,
        "Unable to determine existing feature code.\n"
    );

    exit(1);
}
