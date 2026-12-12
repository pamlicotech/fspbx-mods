<?php

namespace App\Services\Wallpaper;

use App\Models\Wallpaper\WallpaperLibrary;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

class WallpaperDefaultService
{
    private function scopeKey(?string $domainUuid): string
    {
        if ($domainUuid === null) {
            return 'global';
        }

        if (!Str::isUuid($domainUuid)) {
            throw new InvalidArgumentException(
                'Invalid wallpaper domain.'
            );
        }

        return 'domain:' . strtolower($domainUuid);
    }

    public function getDefault(?string $domainUuid): array
    {
        $row = DB::table('wallpaper_defaults')
            ->where(
                'scope_key',
                $this->scopeKey($domainUuid)
            )
            ->first();

        return [
            'mode' => $row?->mode
                ?? ($domainUuid === null
                    ? 'unmanaged'
                    : 'inherit'),

            'library_uuid' => $row?->library_uuid,
        ];
    }

    public function setDefault(
        ?string $domainUuid,
        string $mode,
        ?string $libraryUuid = null
    ): array {
        $allowed = $domainUuid === null
            ? ['library', 'unmanaged']
            : ['inherit', 'library', 'unmanaged'];

        if (!in_array($mode, $allowed, true)) {
            throw new InvalidArgumentException(
                'Invalid default wallpaper mode.'
            );
        }

        $key = $this->scopeKey($domainUuid);

        return DB::transaction(function () use (
            $domainUuid,
            $mode,
            $libraryUuid,
            $key
        ) {
            if ($mode === 'library') {
                if (!Str::isUuid((string) $libraryUuid)) {
                    throw new InvalidArgumentException(
                        'Select a wallpaper library.'
                    );
                }

                $query = WallpaperLibrary::query()
                    ->whereKey($libraryUuid);

                if ($domainUuid === null) {
                    $query->whereNull('domain_uuid');
                } else {
                    $query->where(
                        'domain_uuid',
                        $domainUuid
                    );
                }

                $library = $query
                    ->lockForUpdate()
                    ->firstOrFail();

                if (!$library->master_path) {
                    throw new InvalidArgumentException(
                        'The library requires a master image.'
                    );
                }
            } else {
                $libraryUuid = null;
            }

            DB::table('wallpaper_defaults')->upsert(
                [[
                    'scope_key' => $key,
                    'domain_uuid' => $domainUuid,
                    'library_uuid' => $libraryUuid,
                    'mode' => $mode,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]],
                ['scope_key'],
                [
                    'domain_uuid',
                    'library_uuid',
                    'mode',
                    'updated_at',
                ]
            );

            return $this->getDefault($domainUuid);
        });
    }

    private function result(
        string $source,
        ?WallpaperLibrary $library = null
    ): array {
        return [
            'source' => $source,
            'library_uuid' => $library?->library_uuid,
            'library' => $library,
        ];
    }

    public function resolve(
        string $deviceUuid,
        string $domainUuid
    ): array {
        $assignment = DB::table(
            'wallpaper_device_assignments'
        )
            ->where('device_uuid', $deviceUuid)
            ->where('domain_uuid', $domainUuid)
            ->first();

        $mode = $assignment?->mode ?? 'inherit';

        if ($mode === 'unmanaged') {
            return $this->result('device_unmanaged');
        }

        if ($mode === 'library') {
            $library = WallpaperLibrary::query()
                ->whereKey($assignment->library_uuid)
                ->where(function ($query) use ($domainUuid) {
                    $query->whereNull('domain_uuid')
                        ->orWhere('domain_uuid', $domainUuid);
                })
                ->first();

            return $this->result(
                $library ? 'device' : 'missing',
                $library
            );
        }

        if ($mode !== 'inherit') {
            return $this->result('missing');
        }

        return $this->resolveInherited($domainUuid);
    }

    public function resolveInherited(string $domainUuid): array
    {
        $customer = $this->getDefault($domainUuid);

        if ($customer['mode'] === 'unmanaged') {
            return $this->result('customer_unmanaged');
        }

        if ($customer['mode'] === 'library') {
            $library = WallpaperLibrary::query()
                ->whereKey($customer['library_uuid'])
                ->where('domain_uuid', $domainUuid)
                ->first();

            return $this->result(
                $library ? 'customer' : 'missing',
                $library
            );
        }

        if ($customer['mode'] !== 'inherit') {
            return $this->result('missing');
        }

        $global = $this->getDefault(null);

        if ($global['mode'] === 'library') {
            $library = WallpaperLibrary::query()
                ->whereKey($global['library_uuid'])
                ->whereNull('domain_uuid')
                ->first();

            return $this->result(
                $library ? 'global' : 'missing',
                $library
            );
        }

        return $this->result('unmanaged');
    }
}
