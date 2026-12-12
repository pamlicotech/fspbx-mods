<?php

namespace App\Services\Wallpaper;

class InventoryService
{
    private array $profiles;

    public function __construct(array $profiles)
    {
        $this->profiles = $profiles;
    }

    private function normalize(string $value): string
    {
        return strtoupper(
            preg_replace('/[^a-zA-Z0-9]/', '', $value)
        );
    }

    public function modelsForVendor(string $vendor): array
    {
        return $this->profiles[strtolower(trim($vendor))] ?? [];
    }

    public function identify(array $device): array
    {
        $vendor = strtolower(trim(
            (string) ($device['device_vendor'] ?? '')
        ));

        $profiles = $this->modelsForVendor($vendor);

        $candidates = [
            'manual' => $device['model_override'] ?? '',
            'configured_model' =>
                $device['device_model'] ?? '',
            'template' =>
                $device['template_name'] ?? '',
            'user_agent' =>
                $device['device_provisioned_agent'] ?? '',
        ];

        foreach ($candidates as $source => $candidate) {
            $candidate = $this->normalize(
                (string) $candidate
            );

            if ($candidate === '') {
                continue;
            }

            foreach ($profiles as $model => $resolution) {
                $normalizedModel = $this->normalize($model);

                $matched = $source === 'user_agent'
                    ? str_contains(
                        $candidate,
                        $normalizedModel
                    )
                    : $candidate === $normalizedModel;

                if (!$matched) {
                    continue;
                }

                return [
                    'vendor' => $vendor,
                    'model' => $model,
                    'resolution' => $resolution,
                    'source' => $source,
                    'status' => $resolution === null
                        ? 'no_display'
                        : 'identified',
                ];
            }
        }

        return [
            'vendor' => $vendor,
            'model' => null,
            'resolution' => null,
            'source' => null,
            'status' => 'unknown',
        ];
    }

    public function summarize(iterable $devices): array
    {
        $result = [
            'total' => 0,
            'identified' => 0,
            'unknown' => 0,
            'no_display' => 0,
            'resolutions' => [],
            'models' => [],
        ];

        foreach ($devices as $device) {
            $result['total']++;

            $info = $this->identify((array) $device);

            $result[$info['status']]++;

            if ($info['status'] !== 'identified') {
                continue;
            }

            [$width, $height] = $info['resolution'];

            $key = "{$width}x{$height}";

            if (!isset($result['resolutions'][$key])) {
                $result['resolutions'][$key] = [
                    'width' => $width,
                    'height' => $height,
                    'quantity' => 0,
                    'models' => [],
                ];
            }

            $result['resolutions'][$key]['quantity']++;

            $model = $info['vendor'] . ' ' .
                $info['model'];

            if (!isset(
                $result['resolutions'][$key]['models'][$model]
            )) {
                $result['resolutions'][$key]['models'][$model] = 0;
            }

            $result['resolutions'][$key]['models'][$model]++;

            $result['models'][$model] =
                ($result['models'][$model] ?? 0) + 1;
        }

        ksort($result['resolutions']);
        ksort($result['models']);

        return $result;
    }
}
