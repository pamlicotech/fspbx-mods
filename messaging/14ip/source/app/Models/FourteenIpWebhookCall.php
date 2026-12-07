<?php

namespace App\Models;

use Illuminate\Http\Request;
use Spatie\WebhookClient\WebhookConfig;
use Spatie\WebhookClient\Models\WebhookCall;

class FourteenIpWebhookCall extends WhCall
{
    public static function storeWebhook(
        WebhookConfig $config,
        Request $request
    ): WebhookCall {
        $payload = $request->json()->all();

        unset($payload['token']);
        unset($payload['_14ip_route']);

        if (($payload['type'] ?? null) === 'MMS') {
            $route = $request->attributes->get(
                'fourteenip_authenticated_route'
            );

            if (!is_array($route)) {
                throw new \RuntimeException(
                    'Authenticated MMS route is missing.'
                );
            }

            // Only retain supported message fields.
            $payload = array_intersect_key(
                $payload,
                array_flip([
                    'uuid', 'type', 'from',
                    'to', 'content', 'media'
                ])
            );

            // Remove presentation attachments before database storage.
            $payload['media'] = array_values(array_filter(
                $payload['media'] ?? [],
                function ($item) {
                    return is_array($item)
                        && in_array(
                            strtolower(ltrim($item['ext'] ?? '', '.')),
                            ['jpg', 'jpeg', 'png'],
                            true
                        );
                }
            ));

            $payload['_14ip_route'] = $route;
        }

        return static::create([
            'name' => $config->name,
            'url' => $request->url(),
            'headers' => [],
            'payload' => $payload,
            'exception' => null,
        ]);
    }
}
