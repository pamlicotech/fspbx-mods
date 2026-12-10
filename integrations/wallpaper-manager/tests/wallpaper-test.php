<?php

if (!extension_loaded('pdo_sqlite')) {
    echo "TEST BLOCKED: PHP SQLite driver missing.\n";
    exit(2);
}

umask(0077);

require '/var/www/fspbx/vendor/autoload.php';

$app = require '/var/www/fspbx/bootstrap/app.php';

$app->make(
    Illuminate\Contracts\Console\Kernel::class
)->bootstrap();

use Illuminate\Support\Facades\DB;
use App\Models\Wallpaper\WallpaperLibrary;
use App\Services\Wallpaper\ImageService;
use App\Services\Wallpaper\WallpaperService;

foreach (glob(__DIR__ . '/../app/Models/Wallpaper/*.php')
    as $file) {
    require_once $file;
}

require_once __DIR__ .
    '/../app/Services/Wallpaper/ImageService.php';

require_once __DIR__ .
    '/../app/Services/Wallpaper/WallpaperService.php';

config([
    'database.connections.wallpaper_test' => [
        'driver' => 'sqlite',
        'database' => ':memory:',
        'prefix' => '',
        'foreign_key_constraints' => true,
    ],
    'database.default' => 'wallpaper_test',
]);

DB::purge('wallpaper_test');

if (DB::connection()->getDriverName() !== 'sqlite' ||
    DB::connection()->getDatabaseName() !== ':memory:') {
    throw new RuntimeException(
        'Unsafe database connection. Test aborted.'
    );
}

$migration = require __DIR__ .
    '/../database/migrations/' .
    '2026_12_10_100001_create_wallpaper_manager_tables.php';

$migration->up();

echo "ISOLATED DATABASE: PASSED\n";

function check(bool $result, string $message): void
{
    if (!$result) {
        throw new RuntimeException(
            "FAILED: {$message}"
        );
    }

    echo "{$message}: PASSED\n";
}

function makeImage(
    string $path,
    int $width,
    int $height,
    array $color
): void {
    $image = imagecreatetruecolor(
        $width, $height
    );

    imagefill(
        $image, 0, 0,
        imagecolorallocate($image, ...$color)
    );

    imagepng($image, $path);
    imagedestroy($image);
}

$root = '/tmp/fspbx-wallpaper-lifecycle-' .
    bin2hex(random_bytes(8));

mkdir($root, 0700, true);

makeImage(
    "$root/master.png",
    1920, 1080,
    [20, 50, 100]
);

makeImage(
    "$root/new-master.png",
    1920, 1080,
    [100, 50, 20]
);

makeImage(
    "$root/custom.png",
    480, 272,
    [30, 150, 70]
);

$service = new WallpaperService(
    new ImageService(),
    $root
);

$library = WallpaperLibrary::create([
    'name' => 'Pamlico Tech Test',
    'resize_mode' => 'fit',
    'enabled' => false,
]);

$library = $service->setMaster(
    $library,
    "$root/master.png"
);

check(
    !empty($library->master_path),
    'MASTER UPLOAD'
);

$first = $service->ensureSize(
    $library, 480, 272
);

check(
    $first->imageSource() === 'generated',
    'ON-DEMAND GENERATION'
);

$cached = $service->ensureSize(
    $library, 480, 272
);

check(
    $first->generated_path ===
        $cached->generated_path,
    'CACHE REUSE'
);

$custom = $service->setCustom(
    $library, 480, 272,
    "$root/custom.png"
);

$customPath = $custom->custom_path;

$customHash = hash_file(
    'sha256',
    "$root/$customPath"
);

check(
    $custom->imageSource() === 'custom',
    'CUSTOM OVERRIDE'
);

$library = $service->setMaster(
    $library,
    "$root/new-master.png"
);

$protected = $service->ensureSize(
    $library, 480, 272, true
);

check(
    $protected->custom_enabled &&
    $protected->activePath() === $customPath &&
    hash_file('sha256', "$root/$customPath") ===
        $customHash,
    'CUSTOM PROTECTION AFTER MASTER REPLACEMENT'
);

$reverted = $service->revert(
    $library, 480, 272
);

check(
    !$reverted->custom_enabled &&
    $reverted->imageSource() === 'generated' &&
    $reverted->generated_path !==
        $first->generated_path &&
    $reverted->custom_path === $customPath &&
    hash_file('sha256', "$root/$customPath") ===
        $customHash,
    'REVERT TO CURRENT MASTER'
);

$restored = $service->restoreCustom(
    $library, 480, 272
);

check(
    $restored->activePath() === $customPath &&
    $restored->custom_enabled,
    'RESTORE CUSTOM IMAGE'
);

$inventory = [
    'resolutions' => [
        '320x240' => [
            'width' => 320,
            'height' => 240,
            'quantity' => 8,
        ],
        '480x272' => [
            'width' => 480,
            'height' => 272,
            'quantity' => 3,
        ],
        '1024x600' => [
            'width' => 1024,
            'height' => 600,
            'quantity' => 1,
        ],
    ],
];

$result = $service->generateRequired(
    $library,
    $inventory,
    true
);

check(
    count($result) === 3 &&
    $result['480x272']['source'] === 'custom' &&
    $library->variants()->count() === 3,
    'INVENTORY-BASED GENERATION'
);

check(
    hash_file('sha256', "$root/$customPath") ===
        $customHash,
    'FINAL CUSTOM FILE INTEGRITY'
);

echo "TEST DIRECTORY: {$root}\n";
echo "ALL WALLPAPER LIFECYCLE TESTS PASSED\n";
