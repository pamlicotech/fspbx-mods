<?php

namespace App\Services\Firmware;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class FirmwareCatalog
{
    public static function visibleReleases(string $domainUuid)
    {
        return DB::table('phone_firmware_releases')->where(function ($query) use ($domainUuid) {
            $query->whereNull('domain_uuid')->orWhere('domain_uuid', $domainUuid);
        });
    }

    public static function artifact(string $sha256): string
    {
        return 'phone-firmware/' . $sha256;
    }

    public static function store(UploadedFile $file): string
    {
        $sha256 = hash_file('sha256', $file->getPathname());

        if ($sha256 === false) {
            throw new RuntimeException('Unable to hash the firmware upload.');
        }

        $artifact = self::artifact($sha256);
        $disk = Storage::disk('local');
        $path = $disk->path($artifact);

        if (!is_file($path)) {
            $disk->makeDirectory(dirname($artifact));
            $temporary = tempnam(dirname($path), 'upload-');

            if ($temporary === false) {
                throw new RuntimeException('Unable to stage the firmware upload.');
            }

            try {
                if (!copy($file->getPathname(), $temporary) ||
                    hash_file('sha256', $temporary) !== $sha256 ||
                    !rename($temporary, $path)
                ) {
                    throw new RuntimeException('Unable to store the firmware upload.');
                }
            } finally {
                if (is_file($temporary)) {
                    unlink($temporary);
                }
            }
        }

        return $sha256;
    }

    public static function model(string $value): string
    {
        return strtoupper(preg_replace('/^SIP-/i', '', trim($value)));
    }

    public static function models(object $release): array
    {
        return json_decode($release->models, true, flags: JSON_THROW_ON_ERROR);
    }
}
