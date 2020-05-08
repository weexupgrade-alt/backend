<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Default BearyChat Client Name
    |--------------------------------------------------------------------------
    |
    | Here you may specify which of the BearyChat clients below you wish to use
    | as your default client.
    |
    */

    'default' => env('BEARYCHAT_CLIENT', 'default'),

    /*
    |--------------------------------------------------------------------------
    | Clients Defaults
    |--------------------------------------------------------------------------
    |
    | Here you may specify some defaults for all clients.
    |
    | Supported keys: 'webhook', 'message_defaults'.
    |
    | All possible keys for 'message_defaults' are listed in `MessageDefaults`:
    | "channel", "user", "markdown" (boolean), "notification", "attachment_color".
    |
    */

    'clients_defaults' => [
        'default'
    ],

    /*
    |--------------------------------------------------------------------------
    | BearyChat Clients
    |--------------------------------------------------------------------------
    |
    | Here are each of the BearyChat clients setup for your application.
    |
    | Supported keys: 'webhook', 'message_defaults'.
    |
    */

    'clients' => [
        'default' => [
            'webhook' => env('BEARYCHAT_WEEBHOOK', 'https://hook.bearychat.com/=bwEyr/incoming/6b861476c8dcf249d0e293b8d24a6f16'),
            'message_defaults' => [
                //
            ],
        ],

    ],

];
