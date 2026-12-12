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
        $result = $this->dispatch([$deviceUuid], $domainUuid, 'provision');

        return [
            'status' => match (true) {
                $result['queued'] > 0 => 'queued',
                $result['no_line'] > 0 => 'no_line',
                $result['not_registered'] > 0 => 'not_registered',
                $result['ambiguous'] > 0 => 'ambiguous',
                default => 'unsupported',
            },
            'queued' => $result['queued'],
        ];
    }

    public function dispatch(array $deviceUuids, string $domainUuid, string $action): array
    {
        $devices = Devices::query()
            ->where('domain_uuid', $domainUuid)
            ->whereIn('device_uuid', $deviceUuids)
            ->with('lines')
            ->get();

        $result = [
            'queued' => 0,
            'no_line' => count($deviceUuids) - $devices->count(),
            'not_registered' => 0,
            'ambiguous' => 0,
            'unsupported' => 0,
        ];

        $targets = $devices->map(function ($device) use (&$result) {
            $line = $device->lines->first();

            if (!$line || !$line->auth_id || !$line->server_address) {
                $result['no_line']++;
                return null;
            }

            return $line->auth_id . '@' . $line->server_address;
        })->filter()->countBy();

        if ($targets->isEmpty()) {
            return $result;
        }

        $registrations = collect(app(FreeswitchEslService::class)->getAllSipRegistrations())
            ->groupBy(fn ($registration) => (string) ($registration['user'] ?? ''));

        $matched = collect();
        foreach ($targets as $target => $deviceCount) {
            $matches = $registrations->get($target, collect());
            if ($matches->isEmpty()) {
                $result['not_registered'] += $deviceCount;
            } elseif ($deviceCount !== 1 || $matches->count() !== 1) {
                $result['ambiguous'] += $deviceCount;
            } else {
                $matched->push($matches->first());
            }
        }

        if ($matched->isNotEmpty()) {
            $result['queued'] = app(DeviceActionService::class)->scheduleDeviceActions($matched, $action);
            $result['unsupported'] = $matched->count() - $result['queued'];
        }

        return $result;
    }
}
