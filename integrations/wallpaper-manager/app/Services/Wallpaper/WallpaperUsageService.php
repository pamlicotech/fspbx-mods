<?php

namespace App\Services\Wallpaper;

use App\Models\Wallpaper\WallpaperLibrary;
use Illuminate\Support\Facades\DB;

class WallpaperUsageService
{
    public function summarize(WallpaperLibrary $library): array
    {
        $result = [
            'assigned' => 0,
            'global' => 0,
            'customer' => 0,
            'device' => 0,
            'unknown' => 0,
            'no_display' => 0,
            'resolutions' => [],
        ];

        $query = DB::table('v_devices as d')
            ->leftJoin(
                'provisioning_templates as p',
                'd.device_template_uuid',
                '=',
                'p.template_uuid'
            )
            ->leftJoin('wallpaper_device_assignments as a', function ($join) {
                $join->on('a.device_uuid', '=', 'd.device_uuid')
                    ->on('a.domain_uuid', '=', 'd.domain_uuid');
            })
            ->select(
                'd.device_uuid',
                'd.domain_uuid',
                'd.device_vendor',
                'd.device_model',
                'a.model_override',
                'd.device_provisioned_agent',
                'p.name as template_name'
            )
            ->whereNotNull('d.domain_uuid');

        if ($library->domain_uuid !== null) {
            $query->where(
                'd.domain_uuid',
                $library->domain_uuid
            );
        }

        $scanner = new InventoryService(
            config('phone-display-profiles', [])
        );

        $defaults = app(WallpaperDefaultService::class);

        foreach (
            $query->orderBy('d.device_uuid')->cursor()
            as $device
        ) {
            $effective = $defaults->resolve(
                (string) $device->device_uuid,
                (string) $device->domain_uuid
            );

            if (
                $effective['library_uuid'] !==
                $library->library_uuid
            ) {
                continue;
            }

            $info = $scanner->identify((array) $device);

            if ($info['status'] === 'unknown') {
                $result['unknown']++;
                continue;
            }

            if ($info['status'] === 'no_display') {
                $result['no_display']++;
                continue;
            }

            if ($info['status'] !== 'identified') {
                continue;
            }

            $result['assigned']++;

            $source = $effective['source'];

            if (in_array(
                $source,
                ['global', 'customer', 'device'],
                true
            )) {
                $result[$source]++;
            }

            [$width, $height] = $info['resolution'];

            $key = "{$width}x{$height}";

            if (!isset($result['resolutions'][$key])) {
                $result['resolutions'][$key] = [
                    'width' => $width,
                    'height' => $height,
                    'quantity' => 0,
                    'global' => 0,
                    'customer' => 0,
                    'device' => 0,
                ];
            }

            $result['resolutions'][$key]['quantity']++;

            if (in_array(
                $source,
                ['global', 'customer', 'device'],
                true
            )) {
                $result['resolutions'][$key][$source]++;
            }
        }

        ksort($result['resolutions']);

        return $result;
    }
}
