<?php

namespace App\Services\Messaging\Providers;

use App\Services\Messaging\Data\DownloadedMediaData;
use App\Services\Messaging\Data\InboundMessageEventData;
use Spatie\WebhookClient\Models\WebhookCall;
use RuntimeException;

class FourteenIpWebhookParser implements MessagingWebhookParser
{
    protected array $inlineMedia = [];
    protected ?array $mmsRoute = null;

    public function parse(WebhookCall $webhookCall): iterable
    {
        $payload = $webhookCall->payload ?? [];

        $this->inlineMedia = [];
        $this->mmsRoute = null;

        if (($payload['type'] ?? null) === 'MMS') {
            yield from $this->parseMms($payload);
            return;
        }


        if (($payload['type'] ?? '') !== 'SMS') {
            return;
        }

        $from = $payload['from'] ?? null;

        // Normalize 14IP sender numbers to E.164.
        if (is_string($from)) {
            $from = trim($from);

            if (preg_match('/^[1-9][0-9]{7,14}$/', $from)) {
                $from = '+' . $from;
            }
        }

        $to = $payload['to'] ?? null;
        $uuid = $payload['uuid'] ?? null;
        $text = $payload['content'] ?? '';

        if (
            !is_string($from) ||
            !is_string($to) ||
            !is_string($uuid) ||
            !is_string($text) ||
            trim($uuid) === '' ||
            !preg_match('/^\+[1-9][0-9]{7,14}$/', $from) ||
            !preg_match('/^\+[1-9][0-9]{7,14}$/', $to)
        ) {
            return;
        }

        yield InboundMessageEventData::from([
            'provider' => '14ip',
            'providerReferenceId' => $uuid,
            'from' => $from,
            'to' => [$to],
            'text' => $text,
            'mediaUrls' => [],
            'providerEvent' => 'incoming_sms',
            'isMms' => false,
        ]);
    }

    protected function parseMms(array $payload): iterable
    {
        $route = $payload['_14ip_route'] ?? null;
        $to = $payload['to'] ?? null;
        $from = $payload['from'] ?? null;
        $uuid = $payload['uuid'] ?? null;
        $text = $payload['content'] ?? '';

        if (is_string($from)) {
            $from = trim($from);

            if (preg_match('/^[1-9][0-9]{7,14}$/', $from)) {
                $from = '+' . $from;
            }
        }

        if (
            !is_string($to) || !preg_match('/^\+[1-9][0-9]{7,14}$/', $to)
            || !is_array($route)
            || !is_string($uuid)
            || !\Illuminate\Support\Str::isUuid($uuid)
            || !is_string($from)
            || !preg_match('/^\+[1-9][0-9]{7,14}$/', $from)
            || !is_string($text)
            || !is_array($payload['media'] ?? null)
        ) {
            throw new RuntimeException('Invalid inbound MMS event.');
        }

        $destinations = \App\Models\SmsDestinations::whereIn(
            'destination',
            [$to, ltrim($to, '+')]
        )->where('enabled', 'true')->get();

        if ($destinations->count() !== 1) {
            throw new RuntimeException('MMS destination is ambiguous.');
        }

        $destination = $destinations->first();

        if (
            $destination->carrier !== '14ip'
            || empty($destination->domain_uuid)
            || (string) $destination->domain_uuid
                !== ($route['domain_uuid'] ?? null)
            || (string) $destination->getKey()
                !== ($route['destination_uuid'] ?? null)
        ) {
            throw new RuntimeException('MMS destination authorization changed.');
        }

        $this->mmsRoute = [
            'domain_uuid' => (string) $destination->domain_uuid,
            'destination' => $to,
        ];

        $attachments = app(
            \App\Services\Messaging\FourteenIp\InboundMediaDecoder::class
        )->decode($payload['media']);

        if (!$attachments) {
            throw new RuntimeException('MMS contains no supported images.');
        }

        foreach ($attachments as $index => $attachment) {
            $key = '14ip-inline://' . $uuid . '/'
                . $index . '/' . $attachment->originalName;

            $this->inlineMedia[$key] = $attachment;
        }

        yield InboundMessageEventData::from([
            'provider' => '14ip',
            'providerReferenceId' => $uuid,
            'from' => $from,
            'to' => [$to],
            'text' => $text,
            'mediaUrls' => array_keys($this->inlineMedia),
            'providerEvent' => 'incoming_mms',
            'isMms' => true,
        ]);
    }

    public function assertMmsRoute(
        string $domainUuid,
        string $destination
    ): void {
        if (
            !$this->mmsRoute
            || $domainUuid !== $this->mmsRoute['domain_uuid']
            || ltrim($destination, '+')
                !== ltrim($this->mmsRoute['destination'], '+')
        ) {
            throw new RuntimeException(
                'Resolved MMS route does not match authenticated domain.'
            );
        }
    }

    public function downloadMedia(string $url): DownloadedMediaData
    {
        if (!isset($this->inlineMedia[$url])) {
            throw new RuntimeException('Unknown inline MMS attachment.');
        }

        return $this->inlineMedia[$url];
    }
}
