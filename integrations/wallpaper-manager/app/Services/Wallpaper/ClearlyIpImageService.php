<?php

namespace App\Services\Wallpaper;

use GdImage;
use RuntimeException;

class ClearlyIpImageService
{
    private const MAX_BYTES = 95000;

    public function prepare(
        string $source,
        int $width,
        int $height
    ): string {
        if (!is_file($source) || !is_readable($source)) {
            throw new RuntimeException(
                'ClearlyIP wallpaper source unavailable.'
            );
        }

        $info = getimagesize($source);

        if (!$info ||
            $info[2] !== IMAGETYPE_PNG ||
            $info[0] !== $width ||
            $info[1] !== $height ||
            $width < 1 || $height < 1 ||
            $width > 4096 || $height > 4096) {
            throw new RuntimeException(
                'Invalid ClearlyIP wallpaper dimensions or format.'
            );
        }

        $hash = hash_file('sha256', $source);

        if ($hash === false) {
            throw new RuntimeException(
                'Unable to hash wallpaper.'
            );
        }

        $directory = dirname($source) . '/clearlyip';

        $filename = sprintf(
            'cip_%dx%d_%s.png',
            $width,
            $height,
            substr($hash, 0, 24)
        );

        $destination = $directory . '/' . $filename;

        if (strlen($filename) >= 48) {
            throw new RuntimeException(
                'ClearlyIP filename too long.'
            );
        }

        if (is_file($destination) &&
            $this->valid($destination, $width, $height)) {
            return $destination;
        }

        if (!is_dir($directory) &&
            !@mkdir($directory, 0755, true) &&
            !is_dir($directory)) {
            throw new RuntimeException(
                'Unable to create ClearlyIP image directory.'
            );
        }

        $temporary = tempnam($directory, '.cip_');

        if ($temporary === false) {
            throw new RuntimeException(
                'Unable to create temporary image.'
            );
        }

        try {
            // Preserve original quality whenever possible.
            if (filesize($source) <= self::MAX_BYTES) {
                if (!copy($source, $temporary)) {
                    throw new RuntimeException(
                        'Unable to copy wallpaper.'
                    );
                }

                if ($this->valid(
                    $temporary, $width, $height
                )) {
                    $this->publish(
                        $temporary, $destination
                    );

                    return $destination;
                }
            }

            // Try maximum lossless PNG compression,
            // followed by progressively smaller palettes.
            foreach ([0, 256, 192, 128, 96, 64, 32, 16, 8, 4, 2] as $colors) {
                $image = imagecreatefrompng($source);

                if (!$image instanceof GdImage) {
                    throw new RuntimeException(
                        'Unable to load wallpaper.'
                    );
                }

                try {
                    if ($colors > 0) {
                        if (!imagetruecolortopalette(
                            $image, false, $colors
                        )) {
                            continue;
                        }
                    }

                    if (!imagepng(
                        $image, $temporary, 9
                    )) {
                        continue;
                    }
                } finally {
                    imagedestroy($image);
                }

                if ($this->valid(
                    $temporary, $width, $height
                )) {
                    $this->publish(
                        $temporary, $destination
                    );

                    return $destination;
                }
            }

            throw new RuntimeException(
                'Unable to produce ClearlyIP wallpaper below 95 KB.'
            );
        } finally {
            if (is_file($temporary)) {
                unlink($temporary);
            }
        }
    }

    private function valid(
        string $path,
        int $width,
        int $height
    ): bool {
        clearstatcache(true, $path);

        $size = filesize($path);
        $info = @getimagesize($path);

        return $size !== false &&
            $size > 0 &&
            $size <= self::MAX_BYTES &&
            $info &&
            $info[2] === IMAGETYPE_PNG &&
            $info[0] === $width &&
            $info[1] === $height;
    }

    private function publish(
        string $temporary,
        string $destination
    ): void {
        if (!chmod($temporary, 0644) ||
            !rename($temporary, $destination)) {
            throw new RuntimeException(
                'Unable to publish ClearlyIP wallpaper.'
            );
        }
    }
}
