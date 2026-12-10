<?php

namespace App\Services\Wallpaper;

use App\Models\Devices;
use App\Models\ProvisioningTemplate;
use App\Models\Wallpaper\WallpaperLibrary;
use Illuminate\Support\Facades\DB;

class ProvisioningWallpaperResolver
{
    public function resolve(
        Devices $device,
        ProvisioningTemplate $template,
        array $settings
    ): array {
        $vendor = strtolower((string) $template->vendor);

        if (!in_array($vendor, ['yealink', 'clearlyip'], true)) {
            return $settings;
        }

        if ($vendor !== strtolower((string) $device->device_vendor)) {
            return $settings;
        }

        $assignment = DB::table('wallpaper_device_assignments')
            ->where('device_uuid', $device->device_uuid)
            ->where('domain_uuid', $device->domain_uuid)
            ->where('mode', 'library')
            ->first();

        if (!$assignment || !$assignment->library_uuid) {
            return $settings;
        }

        $library = WallpaperLibrary::query()
            ->whereKey($assignment->library_uuid)
            ->where(function ($query) use ($device) {
                $query->whereNull('domain_uuid')
                    ->orWhere('domain_uuid', $device->domain_uuid);
            })
            ->first();

        if (!$library) {
            return $settings;
        }

        $inventory = new InventoryService(
            config('phone-display-profiles', [])
        );

        $phone = $inventory->identify([
            'device_vendor' => $device->device_vendor,
            'device_model' => $device->device_model,
            'device_provisioned_agent' =>
                $device->device_provisioned_agent,
            'template_name' => $template->name,
        ]);

        if ($phone['status'] !== 'identified') {
            return $settings;
        }

        [$width, $height] = $phone['resolution'];

        $variant = $library->variants()
            ->where('width', $width)
            ->where('height', $height)
            ->first();

        $path = $variant?->activePath();

        if (!$path) {
            return $settings;
        }

        if (!preg_match(
            '~^wallpapers/[a-zA-Z0-9/_-]+\.png$~D',
            $path
        )) {
            return $settings;
        }

        if (!is_readable(public_path($path))) {
            return $settings;
        }

        $service = new WallpaperService(
            new ImageService(),
            public_path()
        );

        $url = $service->publicUrl(
            $path,
            config('app.url')
        );

        if (!filter_var($url, FILTER_VALIDATE_URL)
            || !in_array(
                parse_url($url, PHP_URL_SCHEME),
                ['http', 'https'],
                true
            )
        ) {
            return $settings;
        }

        $filename = basename($path);

        if ($vendor === 'yealink') {

            $key = match (
                strtolower((string) $template->name)
            ) {
                't3', 't4', 't4w', 't5',
                'yealink_t5_corrected'
                    => 'yealink_t46u_wallpaper',

                't7', 't7w'
                    => 'yealink_t7_wallpaper',

                't8', 't8w'
                    => 'yealink_t8_wallpaper',

                default => null,
            };

            if ($key !== null) {
                $settings[$key] = $url;
                $settings[$key . '_filename'] = $filename;
            }
        }

        if ($vendor === 'clearlyip') {
            if (preg_match(
                '/cip-(230|250|270|280|290)/i',
                (string) $template->name,
                $matches
            )) {
                $key = 'clearlyip_' .
                    $matches[1] .
                    '_background_url';

                $settings[$key] = $url;
            }
        }

        return $settings;
    }
}
