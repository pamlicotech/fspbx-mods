<?php

namespace App\Services\Messaging\Outbound\Providers;

use App\Models\Messages;
use App\Models\SmsDestinations;
use App\Models\FourteenIpTrunkingProfile;
use App\Services\Messaging\Outbound\Contracts\OutboundProviderInterface;
use App\Services\Messaging\Outbound\Data\OutboundSendResultData;
use Illuminate\Support\Facades\Http;
use Throwable;

class FourteenIpOutboundProvider implements OutboundProviderInterface
{
    public function send(Messages $message): OutboundSendResultData
    {
        try {
            $from = $this->normalizeNumber($message->source);
            $to = $this->normalizeNumber($message->destination);
            $text = (string) ($message->message ?? '');

            if (!$from || !$to) {
                return $this->failure('Invalid telephone number.');
            }

            if (empty($message->domain_uuid)) {
                return $this->failure('Message has no assigned domain.');
            }

            if (!empty($message->message_group_uuid)) {
                return $this->failure(
                    '14IP group messaging is not yet supported.'
                );
            }

            if (!in_array(
                strtolower((string) $message->type),
                ['sms', 'mms'],
                true
            )) {
                return $this->failure('Unsupported message type.');
            }

            if (trim($text) === '' && empty($message->media)) {
                return $this->failure('Message has no text or media.');
            }

            $destinations = SmsDestinations::whereIn(
                'destination',
                [$from, ltrim($from, '+')]
            )->where('enabled', 'true')->get();

            if ($destinations->count() !== 1) {
                return $this->failure(
                    'Sending DID is missing or ambiguous.'
                );
            }

            $destination = $destinations->first();

            if (
                $destination->carrier !== '14ip'
                || (string) $destination->domain_uuid
                    !== (string) $message->domain_uuid
            ) {
                return $this->failure(
                    'Sending DID is not authorized for this domain.'
                );
            }

            if (empty($destination->fourteenip_profile_uuid)) {
                return $this->failure(
                    'No 14IP trunking profile assigned.'
                );
            }

            $profile = FourteenIpTrunkingProfile::where(
                'profile_uuid',
                $destination->fourteenip_profile_uuid
            )->where(
                'domain_uuid',
                $message->domain_uuid
            )->where('enabled', true)->first();

            if (!$profile || empty($profile->api_token)) {
                return $this->failure(
                    '14IP credentials unavailable or disabled.'
                );
            }

            try {
                $media = app(
                    \App\Services\Messaging\FourteenIp\OutboundMediaEncoder::class
                )->encode($message);
            } catch (Throwable $e) {
                return $this->failure(
                    'Unable to prepare MMS attachments. Verify file format, size and storage availability.'
                );
            }

            $payload = [
                'type' => empty($media) ? 'sms' : 'mms',
                'from' => $from,
                'to' => $to,
                'content' => $text,
            ];

            if (!empty($media)) {
                $payload['media'] = $media;
            }

            $response = Http::withHeaders([
                'X-Token' => $profile->api_token,
                'User-Agent' => config('fourteenip.user_agent'),
            ])
                ->acceptJson()
                ->asJson()
                ->connectTimeout(
                    config('fourteenip.connect_timeout', 10)
                )
                ->timeout(
                    config('fourteenip.timeout', 30)
                )
                ->withOptions(['allow_redirects' => false])
                ->post(
                    rtrim(config('fourteenip.base_url'), '/')
                    . config('fourteenip.send_endpoint'),
                    $payload
                );

            $result = $response->json();

            if (!$response->successful()) {
                return $this->failure(
                    '14IP returned HTTP ' . $response->status()
                );
            }

            if (!is_array($result)) {
                return $this->failure('Invalid carrier response.');
            }

            $status = strtolower(
                (string) ($result['status'] ?? '')
            );

            $reference = $result['msgid'] ?? null;

            if (
                !is_string($reference)
                || !\Illuminate\Support\Str::isUuid($reference)
            ) {
                return $this->failure(
                    'Carrier returned no valid message reference.'
                );
            }

            $metadata = [
                'http_status' => $response->status(),
                'status' => $status,
                'msgid' => $reference,
            ];

            if ($status === 'delivered') {
                return new OutboundSendResultData(
                    success: true,
                    status: 'success',
                    providerReferenceId: $reference,
                    providerResponse: $metadata,
                );
            }

            if (in_array($status, ['new', 'pending'], true)) {
                return new OutboundSendResultData(
                    success: true,
                    status: 'queued',
                    providerReferenceId: $reference,
                    providerResponse: $metadata,
                );
            }

            return new OutboundSendResultData(
                success: false,
                status: 'failed',
                providerReferenceId: $reference,
                error: 'Carrier returned an unsuccessful or unknown message status.',
            );

        } catch (Throwable $e) {
            return $this->failure(
                '14IP request could not be completed. Verify delivery before retrying.'
            );
        }
    }

    protected function normalizeNumber(?string $number): ?string
    {
        $number = trim((string) $number);

        if (preg_match('/^[0-9]{10}$/', $number)) {
            $number = '+1' . $number;
        } elseif (preg_match('/^[1-9][0-9]{7,14}$/', $number)) {
            $number = '+' . $number;
        }

        return preg_match('/^\+[1-9][0-9]{7,14}$/', $number)
            ? $number
            : null;
    }

    protected function failure(string $error): OutboundSendResultData
    {
        return new OutboundSendResultData(
            success: false,
            status: 'failed',
            error: $error,
        );
    }
}
