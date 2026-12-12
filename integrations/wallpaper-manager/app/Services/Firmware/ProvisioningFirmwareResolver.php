<?php

namespace App\Services\Firmware;

use App\Models\Devices;
use App\Models\ProvisioningTemplate;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class ProvisioningFirmwareResolver
{
    public const YEALINK_TEMPLATES = [
        't3', 't4', 't4w', 't5', 't7', 't7w', 't8', 't8w', 'yealink_t5_corrected',
    ];

    public static function reportedPhone(string $vendor, string $agent): array
    {
        $pattern = match ($vendor) {
            'yealink' => '/\bYealink\s+(?:SIP-)?(T\d{2}[A-Z]*)(?=\s|\/|$)(?:\s+(\d+(?:\.\d+)+))?/i',
            'clearlyip' => '/\bClearlyIP\s+(CIP-?\d+V\d+)\s+([\d.]+[A-Z0-9]*)/i',
            'grandstream' => '/\bGrandstream\s+Model\s+HW\s+([A-Z0-9-]+)\s+.*?\bSW\s+([\d.]+)/i',
            default => null,
        };

        if ($pattern && preg_match($pattern, $agent, $match)) {
            return [FirmwareCatalog::model($match[1]), $match[2] ?? null];
        }

        return ['', null];
    }

    public static function supportsTemplate(string $vendor, string $templateVendor, string $template): bool
    {
        return strtolower($vendor) === 'yealink' &&
            strtolower($templateVendor) === 'yealink' &&
            in_array(strtolower($template), self::YEALINK_TEMPLATES, true);
    }

    public function resolve(
        Devices $device,
        ProvisioningTemplate $template,
        string $agent,
        array $settings
    ): array {
        if (!self::supportsTemplate(
            (string) $device->device_vendor,
            (string) $template->vendor,
            (string) $template->name
        )) {
            return $settings;
        }

        $configured = FirmwareCatalog::model((string) $device->device_model);
        [$reported] = self::reportedPhone('yealink', $agent);
        if ($reported !== '' && $configured !== '' && $reported !== $configured) {
            return $settings;
        }

        $model = $reported ?: $configured;
        if ($model === '') {
            return $settings;
        }

        $override = DB::table('phone_firmware_overrides')
            ->where('device_uuid', $device->device_uuid)
            ->where('domain_uuid', $device->domain_uuid)
            ->first();

        if (!$override || $override->model !== $model) {
            return $settings;
        }

        $release = FirmwareCatalog::visibleReleases((string) $device->domain_uuid)
            ->find($override->release_id);

        if (!$release || $release->vendor !== 'yealink' ||
            !in_array($model, FirmwareCatalog::models($release), true) ||
            !str_ends_with(strtolower($release->filename), '.rom') ||
            !Storage::disk('local')->exists(FirmwareCatalog::artifact($release->sha256))
        ) {
            return $settings;
        }

        $base = rtrim(config('app.url'), '/');
        if (filter_var($base, FILTER_VALIDATE_URL) && parse_url($base, PHP_URL_SCHEME) === 'https') {
            $settings['yealink_firmware_t46u'] = $base . route('firmware-manager.download', [
                'sha256' => $release->sha256,
                'filename' => $release->filename,
            ], false);
        }

        return $settings;
    }
}
