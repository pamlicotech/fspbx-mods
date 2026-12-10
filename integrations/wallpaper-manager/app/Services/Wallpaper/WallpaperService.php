<?php

namespace App\Services\Wallpaper;

use App\Models\Wallpaper\WallpaperLibrary;
use App\Models\Wallpaper\WallpaperVariant;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class WallpaperService
{
    public function __construct(
        private ImageService $images,
        private string $publicRoot
    ) {}

    private function directory(
        WallpaperLibrary $library,
        string $type
    ): string {
        $scope = $library->domain_uuid
            ? 'domains/' . $library->domain_uuid
            : 'global';

        return rtrim($this->publicRoot, '/') .
            '/wallpapers/' . $scope .
            '/' . $library->library_uuid .
            '/' . $type;
    }

    private function relativePath(string $path): string
    {
        $prefix = rtrim($this->publicRoot, '/') . '/';

        if (!str_starts_with($path, $prefix)) {
            throw new RuntimeException(
                'Invalid wallpaper path.'
            );
        }

        return substr($path, strlen($prefix));
    }

    private function fullPath(string $path): string
    {
        if (!preg_match(
            '~^wallpapers/[a-zA-Z0-9/_-]+\.png$~D',
            $path
        )) {
            throw new RuntimeException(
                'Invalid stored wallpaper path.'
            );
        }

        return rtrim($this->publicRoot, '/') .
            '/' . $path;
    }

    private function validateSize(
        int $width,
        int $height
    ): void {
        if ($width < 1 || $height < 1 ||
            $width > 4096 || $height > 4096) {
            throw new RuntimeException(
                'Invalid wallpaper dimensions.'
            );
        }
    }

    private function lockLibrary(
        WallpaperLibrary $library
    ): WallpaperLibrary {
        return WallpaperLibrary::query()
            ->whereKey($library->library_uuid)
            ->lockForUpdate()
            ->firstOrFail();
    }

    private function variant(
        WallpaperLibrary $library,
        int $width,
        int $height
    ): WallpaperVariant {
        return WallpaperVariant::firstOrCreate([
            'library_uuid' => $library->library_uuid,
            'width' => $width,
            'height' => $height,
        ]);
    }

    public function setMaster(
        WallpaperLibrary $library,
        string $source
    ): WallpaperLibrary {
        return DB::transaction(function () use (
            $library,
            $source
        ) {
            $library = $this->lockLibrary($library);

            $path = $this->images->import(
                $source,
                $this->directory($library, 'original')
            );

            $info = getimagesize($path);

            $library->update([
                'master_path' =>
                    $this->relativePath($path),
                'master_hash' =>
                    hash_file('sha256', $path),
                'master_width' => $info[0],
                'master_height' => $info[1],
            ]);

            return $library->fresh();
        });
    }

    private function generate(
        WallpaperLibrary $library,
        WallpaperVariant $variant,
        bool $force = false
    ): WallpaperVariant {
        if (!$library->master_path ||
            !$library->master_hash) {
            throw new RuntimeException(
                'No master wallpaper has been uploaded.'
            );
        }

        $source = $this->fullPath(
            $library->master_path
        );

        if (!is_file($source)) {
            throw new RuntimeException(
                'Master wallpaper file is missing.'
            );
        }

        $hash = hash(
            'sha256',
            $library->master_hash . ':' .
            $library->resize_mode . ':' .
            $variant->width . ':' .
            $variant->height
        );

        if (!$force &&
            $variant->generated_path &&
            $variant->generated_source_hash === $hash &&
            is_file($this->fullPath(
                $variant->generated_path
            ))) {
            return $variant;
        }

        $path = $this->images->resize(
            $source,
            $this->directory($library, 'generated'),
            $variant->width,
            $variant->height,
            $library->resize_mode
        );

        $variant->update([
            'generated_path' =>
                $this->relativePath($path),
            'generated_source_hash' => $hash,
        ]);

        return $variant->fresh();
    }

    public function ensureSize(
        WallpaperLibrary $library,
        int $width,
        int $height,
        bool $force = false
    ): WallpaperVariant {
        $this->validateSize($width, $height);

        return DB::transaction(function () use (
            $library,
            $width,
            $height,
            $force
        ) {
            $library = $this->lockLibrary($library);

            $variant = $this->variant(
                $library, $width, $height
            );

            if ($variant->custom_enabled) {
                if (!$variant->custom_path ||
                    !is_file($this->fullPath(
                        $variant->custom_path
                    ))) {
                    throw new RuntimeException(
                        'Protected custom image is missing.'
                    );
                }

                return $variant;
            }

            return $this->generate(
                $library,
                $variant,
                $force
            );
        });
    }

    public function setCustom(
        WallpaperLibrary $library,
        int $width,
        int $height,
        string $source
    ): WallpaperVariant {
        $this->validateSize($width, $height);

        return DB::transaction(function () use (
            $library,
            $width,
            $height,
            $source
        ) {
            $library = $this->lockLibrary($library);

            $info = @getimagesize($source);

            if (!$info ||
                $info[0] !== $width ||
                $info[1] !== $height) {
                throw new RuntimeException(
                    "Custom image must be {$width}x{$height}."
                );
            }

            $variant = $this->variant(
                $library, $width, $height
            );

            $path = $this->images->import(
                $source,
                $this->directory($library, 'custom')
            );

            $variant->update([
                'custom_path' =>
                    $this->relativePath($path),
                'custom_enabled' => true,
            ]);

            return $variant->fresh();
        });
    }

    public function revert(
        WallpaperLibrary $library,
        int $width,
        int $height
    ): WallpaperVariant {
        $this->validateSize($width, $height);

        return DB::transaction(function () use (
            $library,
            $width,
            $height
        ) {
            $library = $this->lockLibrary($library);

            $variant = $this->variant(
                $library, $width, $height
            );

            $variant = $this->generate(
                $library,
                $variant,
                true
            );

            $variant->update([
                'custom_enabled' => false,
            ]);

            return $variant->fresh();
        });
    }

    public function restoreCustom(
        WallpaperLibrary $library,
        int $width,
        int $height
    ): WallpaperVariant {
        $this->validateSize($width, $height);

        return DB::transaction(function () use (
            $library,
            $width,
            $height
        ) {
            $library = $this->lockLibrary($library);

            $variant = $this->variant(
                $library, $width, $height
            );

            if (!$variant->custom_path ||
                !is_file($this->fullPath(
                    $variant->custom_path
                ))) {
                throw new RuntimeException(
                    'No previous custom image is available.'
                );
            }

            $variant->update([
                'custom_enabled' => true,
            ]);

            return $variant->fresh();
        });
    }

    public function deleteSize(
        WallpaperLibrary $library,
        int $width,
        int $height
    ): bool {
        $this->validateSize($width, $height);

        return DB::transaction(function () use (
            $library, $width, $height
        ) {
            $library = $this->lockLibrary($library);

            $variant = $library->variants()
                ->where('width', $width)
                ->where('height', $height)
                ->first();

            if (!$variant) {
                return false;
            }

            // Preserve versioned files and existing public URLs.
            return (bool) $variant->delete();
        });
    }

    public function generateRequired(
        WallpaperLibrary $library,
        array $inventory,
        bool $force = false
    ): array {
        $results = [];

        foreach (
            $inventory['resolutions'] ?? []
            as $key => $size
        ) {
            $variant = $this->ensureSize(
                $library,
                (int) $size['width'],
                (int) $size['height'],
                $force
            );

            $results[$key] = [
                'source' => $variant->imageSource(),
                'path' => $variant->activePath(),
                'quantity' => $size['quantity'] ?? 0,
            ];
        }

        return $results;
    }

    public function publicUrl(
        string $path,
        string $baseUrl
    ): string {
        $this->fullPath($path);

        return rtrim($baseUrl, '/') . '/' . $path;
    }
}
