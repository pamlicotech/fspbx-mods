<?php

namespace App\Services\Messaging\FourteenIp;

use App\Models\Messages;
use App\Services\MessageMediaObjectStorageService;
use GuzzleHttp\Psr7\StreamWrapper;
use RuntimeException;

class OutboundMediaEncoder
{
    public function __construct(
        protected MessageMediaObjectStorageService $storage
    ) {}

    public function encode(Messages $message): array
    {
        $items = $message->media ?? [];

        if (!is_array($items)) {
            throw new RuntimeException(
                'Invalid MMS attachment metadata.'
            );
        }

        if ($items === []) {
            return [];
        }

        $maxFiles = 5;
        $maxFileBytes = 1024 * 1024;
        $maxTotalBytes = 3 * 1024 * 1024;

        if (count($items) > $maxFiles) {
            throw new RuntimeException(
                '14IP MMS supports a maximum of five attachments in this configuration.'
            );
        }

        if (empty($message->domain_uuid)) {
            throw new RuntimeException(
                'MMS message has no assigned domain.'
            );
        }

        $media = [];
        $totalBytes = 0;

        foreach ($items as $item) {
            if (
                !is_array($item)
                || empty($item['bucket'])
                || empty($item['object_key'])
            ) {
                throw new RuntimeException(
                    'Attachment is not available in FSPBX object storage.'
                );
            }

            $object = $this->storage->getObjectForDomain(
                $message->domain_uuid,
                $item['bucket'],
                $item['object_key']
            );

            $body = $object['body'];

            $stream = is_resource($body)
                ? $body
                : StreamWrapper::getResource($body);

            try {
                $binary = stream_get_contents(
                    $stream,
                    $maxFileBytes + 1
                );
            } finally {
                fclose($stream);
            }

            if ($binary === false || $binary === '') {
                throw new RuntimeException(
                    'MMS attachment could not be read.'
                );
            }

            $size = strlen($binary);

            if ($size > $maxFileBytes) {
                throw new RuntimeException(
                    'An MMS attachment exceeds the configured 1 MiB limit.'
                );
            }

            $totalBytes += $size;

            if ($totalBytes > $maxTotalBytes) {
                throw new RuntimeException(
                    'Combined MMS attachments exceed the configured 3 MiB limit.'
                );
            }

            $mime = (new \finfo(FILEINFO_MIME_TYPE))
                ->buffer($binary);

            $dimensions = @getimagesizefromstring($binary);

            $extension = match ($mime) {
                'image/jpeg' => 'jpg',
                'image/png' => 'png',
                default => null,
            };

            if (
                !$extension
                || !$dimensions
                || $dimensions['mime'] !== $mime
                || $dimensions[0] <= 0
                || $dimensions[1] <= 0
                || $dimensions[0] * $dimensions[1] > 40000000
            ) {
                throw new RuntimeException(
                    'MMS attachment must be a valid JPEG or PNG image within supported dimensions.'
                );
            }

            $media[] = [
                'fileext' => $extension,
                'base64content' => base64_encode($binary),
            ];
        }

        return $media;
    }
}
