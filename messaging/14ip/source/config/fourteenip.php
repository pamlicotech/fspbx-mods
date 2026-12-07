<?php

return [

    'webhook_base_url' => env(
        'FOURTEENIP_WEBHOOK_BASE_URL',
        env('APP_URL', 'http://localhost')
    ),

    'base_url' => 'https://unity.clearlyip.com/trunking/v1',

    'send_endpoint' => '/sms/message',

    'status_endpoint' => '/sms/message/%s/status',

    'message_endpoint' => '/sms/message/%s',

    'media_endpoint' => '/sms/message/%s/media/%s',

    'token_endpoint' => '/sms/token',

    'connect_timeout' => 10,

    'timeout' => 30,

    'user_agent' => 'FSPBX-14IP/1.0',
];
