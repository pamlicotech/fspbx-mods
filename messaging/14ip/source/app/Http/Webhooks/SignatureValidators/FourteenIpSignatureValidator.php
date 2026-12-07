<?php

namespace App\Http\Webhooks\SignatureValidators;

use App\Models\SmsDestinations;
use Illuminate\Http\Request;
use Spatie\WebhookClient\SignatureValidator\SignatureValidator;
use Spatie\WebhookClient\WebhookConfig;

class FourteenIpSignatureValidator implements SignatureValidator
{
    public function isValid(
        Request $request,
        WebhookConfig $config
    ): bool {
        $provided = $request->query('token');
        $to = $request->json('to');

        if (
            !is_string($provided)
            || !preg_match('/^[a-f0-9]{64}$/', $provided)
            || !is_string($to)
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

        $expected = (string) $destination->webhook_token;


        return $expected !== ''
            && hash_equals($expected, $provided);
    }
}
