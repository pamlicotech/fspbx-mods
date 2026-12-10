<?php

require __DIR__ .
    '/../app/Services/Wallpaper/ImageService.php';

use App\Services\Wallpaper\ImageService;

umask(0077);

$directory = '/tmp/fspbx-wallpaper-test-' .
    bin2hex(random_bytes(6));

mkdir($directory, 0700, true);

$source = $directory . '/test.png';

$image = imagecreatetruecolor(1920, 1080);

$blue = imagecolorallocate($image, 20, 55, 85);
$white = imagecolorallocate($image, 255, 255, 255);

imagefill($image, 0, 0, $blue);

imagestring(
    $image, 5, 850, 500,
    'Pamlico Tech Solutions',
    $white
);

imagepng($image, $source);
imagedestroy($image);

$service = new ImageService();

$master = $service->import(
    $source,
    $directory . '/original'
);

echo "MASTER IMPORT: PASSED\n";

$custom = $service->resize(
    $master,
    $directory . '/custom',
    480,
    272
);

$customHash = hash_file('sha256', $custom);

foreach ([[320,240], [480,272], [1024,600]] as $size) {
    [$w, $h] = $size;

    $file = $service->resize(
        $master,
        $directory . '/generated',
        $w,
        $h
    );

    $info = getimagesize($file);

    if ($info[0] !== $w || $info[1] !== $h) {
        throw new RuntimeException(
            'Incorrect image dimensions'
        );
    }

    echo "RESIZE {$w}x{$h}: PASSED\n";
}

if ($customHash !== hash_file('sha256', $custom)) {
    throw new RuntimeException(
        'Custom image was modified'
    );
}

echo "CUSTOM IMAGE PROTECTION: PASSED\n";
echo "TEST DIRECTORY: {$directory}\n";
echo "ALL TESTS PASSED\n";
