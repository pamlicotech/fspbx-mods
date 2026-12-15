<?php

namespace App\Services\MobileApp;

use App\Models\DefaultSettings;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

class SubscriptionRequestService
{

    private function currentPrice(string $domainUuid): ?string
    {
        $price = trim((string) get_domain_setting(
            'in_call_menu_mobile_monthly_price',
            $domainUuid
        ));

        if (!preg_match('/^\d{1,5}(\.\d{1,2})?$/D', $price)
            || (float) $price > 10000) {
            return null;
        }

        return number_format((float) $price, 2, '.', '');
    }

    public function prepare(
        string $domainUuid,
        $caller,
        $target,
        string $disclosedPrice,
        bool $supportOnly = false
    ): array {
        if (get_domain_setting(
                'in_call_menu_enabled', $domainUuid
            ) !== 'true'
            || get_domain_setting(
                'in_call_menu_subscription_request_enabled', $domainUuid
            ) !== 'true') {
            return ['status' => 'request_disabled'];
        }

        $price = $this->currentPrice($domainUuid);

        if ($price === null || $price !== $disclosedPrice) {
            return ['status' => 'price_changed'];
        }

        $id = (string) Str::uuid();

        Cache::store('redis')->put(
            'mobile-app-recording:' . $id,
            [
                'domain' => $domainUuid,
                'caller' => $caller->extension_uuid,
                'target' => $target->extension_uuid,
                'price' => $price,
                'support_only' => $supportOnly,
            ],
            600
        );

        return [
            'status' => 'prepared',
            'recording_id' => $id,
        ];
    }

    public function submit(
        string $domainUuid,
        $caller,
        $target,
        string $recordingId
    ): string {
        if (
            get_domain_setting(
                'in_call_menu_enabled',
                $domainUuid
            ) !== 'true' ||
            get_domain_setting(
                'in_call_menu_subscription_request_enabled',
                $domainUuid
            ) !== 'true'
        ) {
            return 'request_disabled';
        }

        if (
            $caller->domain_uuid !== $domainUuid ||
            $target->domain_uuid !== $domainUuid
        ) {
            return 'access_denied';
        }

        if (!Str::isUuid($recordingId)) {
            return 'recording_invalid';
        }


        $bindingKey = 'mobile-app-recording:' . $recordingId;

        $binding = Cache::store('redis')->get($bindingKey);

        if (!is_array($binding)
            || ($binding['domain'] ?? null) !== $domainUuid
            || ($binding['caller'] ?? null) !== $caller->extension_uuid
            || ($binding['target'] ?? null) !== $target->extension_uuid) {
            return 'access_denied';
        }

        if ($this->currentPrice($domainUuid) !== $binding['price']) {
            return 'price_changed';
        }

        $directory = '/tmp/fspbx-mobile-app';

        $file = $directory . '/' . $recordingId . '.wav';

        if (
            !is_file($file) ||
            is_link($file) ||
            !is_readable($file) ||
            realpath($file) !== $file ||
            filesize($file) < 16000 ||
            filesize($file) > 5000000
        ) {
            return 'recording_invalid';
        }

        $audio = file_get_contents($file);

        if (
            $audio === false ||
            substr($audio, 0, 4) !== 'RIFF' ||
            substr($audio, 8, 4) !== 'WAVE'
        ) {
            return 'recording_invalid';
        }

        $url = DefaultSettings::where(
            'default_setting_category',
            'mobile_apps'
        )->where(
            'default_setting_subcategory',
            'in_call_menu_discord_webhook'
        )->where(
            'default_setting_enabled',
            'true'
        )->value('default_setting_value');

        $useDiscord = is_string($url) && preg_match(
            '~^https://discord\.com/api/webhooks/[0-9]+/[A-Za-z0-9_-]+$~D',
            $url
        );
        $email = $useDiscord ? '' : trim((string) get_domain_setting(
            'in_call_menu_request_support_email',
            $domainUuid
        ));

        if (!$useDiscord && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return 'request_failed';
        }

        $key = 'mobile-app-request:' .
            $domainUuid . ':' .
            $target->extension_uuid;

        $lock = Cache::store('redis')->lock(
            $key . ':lock',
            60
        );

        if (!$lock->get()) {
            return 'duplicate_request';
        }

        try {
            if (RateLimiter::tooManyAttempts($key, 1)) {
                return 'duplicate_request';
            }

            $mobile = DB::table('mobile_app_users')
                ->where('domain_uuid', $domainUuid)
                ->where(
                    'extension_uuid',
                    $target->extension_uuid
                )->first();

            if ($mobile) {
                return 'subscription_exists';
            }

            $domain = DB::table('v_domains')
                ->where('domain_uuid', $domainUuid)
                ->first();

            $company = $domain->domain_description
                ?? $domain->domain_name
                ?? $domainUuid;

            $targetName = trim(
                ($target->directory_first_name ?? '') .
                ' ' .
                ($target->directory_last_name ?? '')
            );

            $callerName = trim(
                ($caller->directory_first_name ?? '') .
                ' ' .
                ($caller->directory_last_name ?? '')
            );

            $priceText = '$' . $binding['price'] . '/month';

            $supportOnly = ($binding['support_only'] ?? false) === true;
            $fields = [
                ['Customer', $company],
                ['Requested Extension', $target->extension],
                ['Extension Name', $targetName ?: 'Not configured'],
                ['Requesting Extension', $caller->extension],
                ['Requesting Extension Name', $callerName ?: 'Not configured'],
                ['Monthly Price Setting', $priceText],
                ['Recorded Authorization', 'Attached for review'],
                ['Request Status', 'Pending approval'],
                ['Billing Authority', 'Caller confirmed; verify recording'],
                ['Request Source', $supportOnly
                    ? 'Telephone mobile app menu (SIP caller identity unverified)'
                    : 'Telephone mobile app menu'],
                ['Request ID', $recordingId],
            ];

            $title = $supportOnly ? 'Mobile App Support Request' : 'Mobile App Activation Request';
            $description = $supportOnly
                ? 'Verify the caller independently and review the recording before approving mobile app access.'
                : 'Review the recorded billing authorization and verify approval before activating mobile app access.';

            if (!Cache::store('redis')->forget($bindingKey)) {
                return 'access_denied';
            }

            // Prevent duplicate delivery attempts using the
            // configured customer or global cooldown.
            $cooldown = max(1, min(1440, (int) (
                get_domain_setting(
                    'in_call_menu_request_cooldown_minutes',
                    $domainUuid
                ) ?: 60
            )));

            RateLimiter::hit($key, $cooldown * 60);

            if ($useDiscord) {
                $embedFields = [];

                foreach ($fields as [$name, $value]) {
                    $embedFields[] = [
                        'name' => $name,
                        'value' => Str::limit(
                            (string) $value,
                            1000,
                            ''
                        ) ?: 'Not configured',
                        'inline' => true,
                    ];
                }

                $payload = [
                    'username' => 'Pamlico Tech PBX Support',
                    'allowed_mentions' => [
                        'parse' => [],
                    ],
                    'embeds' => [[
                        'title' => $title,
                        'description' => $description,
                        'color' => 3447003,
                        'fields' => $embedFields,
                        'timestamp' => now()->toIso8601String(),
                        'footer' => [
                            'text' => 'Pamlico Tech Solutions | FSPBX',
                        ],
                    ]],
                ];

                $response = Http::timeout(25)
                    ->withOptions([
                        'allow_redirects' => false,
                    ])
                    ->attach(
                        'files[0]',
                        $audio,
                        'billing-authorization.wav',
                        ['Content-Type' => 'audio/wav']
                    )
                    ->post($url . '?wait=true', [
                        'payload_json' => json_encode($payload),
                    ]);

                if (!$response->successful()
                    || !$response->json('id')
                    || !$response->json('attachments.0.id')) {
                    logger()->warning(
                        'Mobile app Discord request failed',
                        [
                            'http_status' => $response->status(),
                            'domain_uuid' => $domainUuid,
                            'request_id' => $recordingId,
                        ]
                    );

                    return 'request_failed';
                }

            } elseif (!$this->sendSupportEmail($email, $title, $description, $fields, $audio)) {
                return 'request_failed';
            }

            logger()->info(
                'Mobile app subscription request submitted',
                [
                    'domain_uuid' => $domainUuid,
                    'caller_uuid' => $caller->extension_uuid,
                    'target_uuid' => $target->extension_uuid,
                    'request_id' => $recordingId,
                ]
            );

            @unlink($file);

            return 'request_success';

        } catch (\Throwable $e) {
            logger()->error(
                'Mobile app subscription request error',
                [
                    'domain_uuid' => $domainUuid,
                    'request_id' => $recordingId,
                    'exception_type' => get_class($e),
                ]
            );

            return 'request_failed';

        } finally {
            $lock->release();
        }
    }
    private function sendSupportEmail(
        string $email,
        string $title,
        string $description,
        array $fields,
        string $audio
    ): bool {
        $body = $description . "\n\n" . implode("\n", array_map(
            fn (array $field) => $field[0] . ': ' . $field[1],
            $fields
        ));

        return Mail::raw($body, function ($message) use ($email, $title, $audio) {
            $message->to($email)
                ->subject($title)
                ->attachData($audio, 'billing-authorization.wav', ['mime' => 'audio/wav']);
        }) !== null;
    }

}
