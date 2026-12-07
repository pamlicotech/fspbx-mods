<?php

namespace App\Services\Messaging\FourteenIp;

use App\Services\Messaging\Data\DownloadedMediaData;
use RuntimeException;

class InboundMediaDecoder
{
    public function decode(array $media): array
    {
        if (count($media) > 10) {
            throw new RuntimeException('Too many inbound MMS parts.');
        }

        $attachments = [];
        $totalBytes = 0;

        foreach ($media as $item) {
            if (!is_array($item)) {
                throw new RuntimeException('Invalid MMS attachment.');
            }

            $ext = $item['ext'] ?? null;
            $data = $item['data'] ?? null;

            if (!is_string($ext) || !is_string($data)) {
                throw new RuntimeException('Invalid MMS attachment fields.');
            }

            $ext = strtolower(ltrim($ext, '.'));

            // Presentation files are never stored or rendered.
            if (in_array($ext, ['html', 'htm', 'smil'], true)) {
                continue;
            }

            if (!in_array($ext, ['jpg', 'jpeg', 'png'], true)) {
                throw new RuntimeException('Unsupported inbound MMS format.');
            }

            // Limit each decoded image to 10 MiB.
            if (strlen($data) > 13981016) {
                throw new RuntimeException('Encoded MMS attachment is too large.');
            }

            $binary = base64_decode($data, true);

            if ($binary === false || $binary === '') {
                throw new RuntimeException('Invalid MMS Base64 data.');
            }

            $size = strlen($binary);
            $totalBytes += $size;

            if (
                $size > 10485760
                || $totalBytes > 20971520
                || count($attachments) >= 5
            ) {
                throw new RuntimeException('MMS attachment limit exceeded.');
            }

            $mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($binary);
            $dimensions = @getimagesizefromstring($binary);

            $expectedMime = $ext === 'png'
                ? 'image/png'
                : 'image/jpeg';

            if (
                $mime !== $expectedMime
                || !$dimensions
                || $dimensions['mime'] !== $mime
                || $dimensions[0] <= 0
                || $dimensions[1] <= 0
                || $dimensions[0] * $dimensions[1] > 40000000
            ) {
                throw new RuntimeException('Invalid inbound MMS image.');
            }

            // Generate a safe filename instead of trusting carrier input.
            $filename = 'attachment-' . (count($attachments) + 1)
                . ($mime === 'image/png' ? '.png' : '.jpg');

            $attachments[] = new DownloadedMediaData(
                binary: $binary,
                originalName: $filename,
                mimeType: $mime,
                size: $size,
                sourceUrl: null,
            );
        }

        return $attachments;
    }
}
