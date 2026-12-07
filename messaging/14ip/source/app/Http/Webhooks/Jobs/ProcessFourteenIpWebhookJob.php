<?php

namespace App\Http\Webhooks\Jobs;

use App\Services\Messaging\Providers\FourteenIpWebhookParser;
use App\Services\Messaging\Providers\MessagingWebhookParser;

class ProcessFourteenIpWebhookJob extends ProcessMessagingWebhookJob
{
    protected function parser(): MessagingWebhookParser
    {
        return app(FourteenIpWebhookParser::class);
    }
}
