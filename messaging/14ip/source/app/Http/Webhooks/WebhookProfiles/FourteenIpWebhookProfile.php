<?php

namespace App\Http\Webhooks\WebhookProfiles;

use App\Models\SmsDestinations;
use App\Services\Messaging\FourteenIp\InboundMediaDecoder;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Spatie\WebhookClient\WebhookProfile\WebhookProfile;

class FourteenIpWebhookProfile implements WebhookProfile
{
    public function shouldProcess(Request $request): bool
    {
        if (strlen($request->getContent()) > 31457280) {
            return false;
        }

        $payload = $request->json()->all();

        $type = $payload['type'] ?? null;
        $from = $payload['from'] ?? null;
        $to = $payload['to'] ?? null;

        if (is_string($from)) {
            $from = trim($from);

            if (preg_match('/^[1-9][0-9]{7,14}$/', $from)) {
                $from = '+' . $from;
            }
        }

        if (
            !in_array($type, ['SMS', 'MMS'], true)
            || !is_string($from)
            || !is_string($to)
            || !is_string($payload['uuid'] ?? null)
            || trim($payload['uuid']) === ''
            || (
                $type === 'SMS'
                && !is_string($payload['content'] ?? null)
            )
            || (
                $type === 'MMS'
                && !is_string($payload['content'] ?? '')
            )
            || !preg_match('/^\+[1-9][0-9]{7,14}$/', $from)
            || !preg_match('/^\+[1-9][0-9]{7,14}$/', $to)
        ) {
            return false;
        }

        $destinations = SmsDestinations::whereIn(
            'destination',
            [$to, ltrim($to, '+')]
        )->where('enabled', 'true')->get();

        if ($destinations->count() !== 1) {
            return false;
        }

        $destination = $destinations->first();

        if ($destination->carrier !== '14ip') {
            return false;
        }

        // Preserve the existing SMS behavior.
        if ($type === 'SMS') {
            return true;
        }

        // Validate inbound MMS destination and customer assignment.
        if (
            !is_string($to) || !preg_match('/^\+[1-9][0-9]{7,14}$/', $to)
            || empty($destination->domain_uuid)
            || !Str::isUuid($payload['uuid'])
            || !is_array($payload['media'] ?? null)
        ) {
            return false;
        }

        try {
            $attachments = app(
                InboundMediaDecoder::class
            )->decode($payload['media']);

            if (!$attachments) {
                return false;
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning(
                '14IP_MMS_REJECTED',
                [
                    'reason' => $e instanceof \RuntimeException
                        ? $e->getMessage()
                        : 'Unexpected attachment validation error',
                    'request_bytes' => strlen($request->getContent()),
                ]
            );

            return false;
        }

        $request->attributes->set(
            'fourteenip_authenticated_route',
            [
                'domain_uuid' => (string) $destination->domain_uuid,
                'destination_uuid' => (string) $destination->getKey(),
            ]
        );

        return true;
    }
}
