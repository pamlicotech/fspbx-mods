<?php

namespace App\Services\Wallpaper;

use RuntimeException;
use GdImage;

class ImageService
{
    private const MAX_BYTES = 20971520;
    private const MAX_PIXELS = 25000000;
    private const MAX_OUTPUT = 4096;

    private function load(string $source): GdImage
    {
        if (!is_file($source) ||
            !is_readable($source) ||
            filesize($source) > self::MAX_BYTES) {
            throw new RuntimeException(
                'Image is missing, unreadable or too large.'
            );
        }

        $info = @getimagesize($source);

        if (!$info ||
            $info[0] * $info[1] > self::MAX_PIXELS) {
            throw new RuntimeException(
                'Invalid image or excessive dimensions.'
            );
        }

        $image = match ($info[2]) {
            IMAGETYPE_PNG => @imagecreatefrompng($source),
            IMAGETYPE_JPEG => @imagecreatefromjpeg($source),
            default => false,
        };

        if (!$image instanceof GdImage) {
            throw new RuntimeException(
                'Only valid PNG and JPEG images are supported.'
            );
        }

        return $image;
    }

    private function save(
        GdImage $image,
        string $directory,
        string $prefix
    ): string {
        if (!is_dir($directory) &&
            !mkdir($directory, 0755, true) &&
            !is_dir($directory)) {
            throw new RuntimeException(
                'Unable to create image directory.'
            );
        }

        $filename = $prefix . '-' .
            bin2hex(random_bytes(16)) . '.png';

        $destination = $directory . '/' . $filename;
        $temporary = tempnam($directory, '.image-');

        if ($temporary === false) {
            throw new RuntimeException(
                'Unable to create temporary file.'
            );
        }

        try {
            if (!imagepng($image, $temporary, 6)) {
                throw new RuntimeException(
                    'Unable to encode image.'
                );
            }

            chmod($temporary, 0644);

            if (!rename($temporary, $destination)) {
                throw new RuntimeException(
                    'Unable to publish image.'
                );
            }
        } finally {
            if (is_file($temporary)) {
                unlink($temporary);
            }
        }

        return $destination;
    }

    public function import(
        string $source,
        string $directory
    ): string {
        $image = $this->load($source);

        try {
            imagesavealpha($image, true);

            return $this->save(
                $image,
                $directory,
                'original'
            );
        } finally {
            imagedestroy($image);
        }
    }

    public function resize(
        string $source,
        string $directory,
        int $width,
        int $height,
        string $mode = 'fit'
    ): string {
        if ($width < 1 || $height < 1 ||
            $width > self::MAX_OUTPUT ||
            $height > self::MAX_OUTPUT) {
            throw new RuntimeException(
                'Invalid output resolution.'
            );
        }

        if (!in_array(
            $mode,
            ['fit', 'crop', 'stretch'],
            true
        )) {
            throw new RuntimeException(
                'Invalid resize mode.'
            );
        }

        $original = $this->load($source);
        $output = imagecreatetruecolor($width, $height);

        try {
            $white = imagecolorallocate(
                $output, 255, 255, 255
            );

            imagefill($output, 0, 0, $white);

            $sw = imagesx($original);
            $sh = imagesy($original);

            if ($mode === 'stretch') {
                $dw = $width;
                $dh = $height;
                $dx = 0;
                $dy = 0;
            } else {
                $scale = $mode === 'crop'
                    ? max($width / $sw, $height / $sh)
                    : min($width / $sw, $height / $sh);

                $dw = max(1, (int) round($sw * $scale));
                $dh = max(1, (int) round($sh * $scale));
                $dx = (int) floor(($width - $dw) / 2);
                $dy = (int) floor(($height - $dh) / 2);
            }

            if (!imagecopyresampled(
                $output,
                $original,
                $dx, $dy,
                0, 0,
                $dw, $dh,
                $sw, $sh
            )) {
                throw new RuntimeException(
                    'Image resizing failed.'
                );
            }

            return $this->save(
                $output,
                $directory,
                "{$width}x{$height}"
            );
        } finally {
            imagedestroy($original);
            imagedestroy($output);
        }
    }
}
