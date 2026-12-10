<?php

namespace App\Services\Wallpaper;

use App\Models\Devices;
use App\Services\DeviceActionService;
use App\Services\FreeswitchEslService;

class WallpaperSyncService
{
    public function synchronize(
        string $deviceUuid,
        string $domainUuid
    ): array {
        $device = Devices::query()
            ->where('device_uuid', $deviceUuid)
            ->where('domain_uuid', $domainUuid)
            ->with('lines')
            ->first();

        $line = $device?->lines->first();

        if (!$line) {
            return [
                'status' => 'no_line',
                'queued' => 0,
            ];
        }

        $registrations = collect(
            app(FreeswitchEslService::class)
                ->getAllSipRegistrations()
        )->filter(function ($reg) use ($line) {

            $parts = explode(
                '@',
                (string) ($reg['user'] ?? ''),
                2
            );

            if (count($parts) !== 2) {
                return false;
            }

            return (string) $line->auth_id === $parts[0]
                && (string) $line->server_address === $parts[1];

        })->values();

        if ($registrations->isEmpty()) {
            return [
                'status' => 'not_registered',
                'queued' => 0,
            ];
        }

        if ($registrations->count() > 1) {
            return [
                'status' => 'ambiguous',
                'queued' => 0,
            ];
        }

        $queued = app(DeviceActionService::class)
            ->scheduleDeviceActions(
                $registrations,
                'provision'
            );

        return [
            'status' => $queued > 0
                ? 'queued'
                : 'unsupported',
            'queued' => $queued,
        ];
    }
}
