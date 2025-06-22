<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Stripe, Mailgun, SparkPost and others. This file provides a sane
    | default location for this type of information, allowing packages
    | to have a conventional place to find your various credentials.
    |
    */

    'mailgun' => [
        'domain' => env('MAILGUN_DOMAIN'),
        'secret' => env('MAILGUN_SECRET'),
    ],

    'ses' => [
        'key' => env('SES_KEY'),
        'secret' => env('SES_SECRET'),
        'region' => 'us-east-1',
    ],

    'sparkpost' => [
        'secret' => env('SPARKPOST_SECRET'),
    ],

    'stripe' => [
        'model' => App\User::class,
        'key' => env('STRIPE_KEY'),
        'secret' => env('STRIPE_SECRET'),
    ],

    'statistics' => [
        'server_uri' => env("STATISTICS_SERVER_URI", "http://127.0.0.1:3000/")
    ],

    'zfiles' => [
        'server_uri' => env("FILE_SERVER_URI", "http://127.0.0.1:8080/"),
        'server_uri_js' => env("FILE_SERVER_URI_JS", "http://127.0.0.1:4000/"),
    ],

    'logistics' => [
        'server_uri' => env("LOGISTICS_URI", "http://127.0.0.1:5000/")
    ],

    'userpanel' => [
        'server_uri' => env("USERPANEL_URI", "http://127.0.0.1:8000/")
    ],
    'sender' => [
        'server_uri' => env("SENDERSERVICE_URI", "http://127.0.0.1:8081/")
    ],
    'data_compass' => [
        'server_uri' => env("DATACOMPASS_URI", "http://127.0.0.1:8789/")
    ],
    'shortlink' => [
        'server_uri' => env("SHORTLINK_URI"),
    ],
    'dispatch_service' => [
        'server_uri' => env("DISPATCHSERVICE_URI", "http://127.0.0.1:8000/")
    ],

    'fedex' => [
        'client_id' => env('FEDEX_CLIENT_ID'),
        'secret_id' => env('FEDEX_SECRET_ID'),
        'scope' => 'OpenApi',
        'redirect_uri' => '/admin/fedex-oauth2/token', // 出口易应用申请时，回调地址需要和此地址完全一样
    ],

    'usps' => [
        'client_id' => env('ZIPTO_USPS_CLIENT_ID'),
        'secret_id' => env('ZIPTO_USPS_SECRET_ID'),
        'scope' => 'OpenApi',
        'redirect_uri' => '/admin/usps-oauth2/token', // 出口易应用申请时，回调地址需要和此地址完全一样
    ],

    'osm' => [
        1 => [
            'clientId' => 1108,
            'accessKey' => '8f5f5048-ef73-1e9d',
            'mid' => 902407897,
            'osmdestination' => 1,
            'costcenter' => 1,
        ],
        2 => [
            'clientId' => 1108,
            'accessKey' => '8f5f5048-ef73-1e9d',
            'mid' => 902407888,
            'osmdestination' => 3,
            'costcenter' => 2,
        ],
        3 => [
            'clientId' => 1108,
            'accessKey' => '8f5f5048-ef73-1e9d',
            'mid' => 902337849,
            'osmdestination' => 3,
            'costcenter' => 3,
        ],
        8 => [
            'clientId' => 1108,
            'accessKey' => '8f5f5048-ef73-1e9d',
            'mid' => 902337849,
            'osmdestination' => 3,
            'costcenter' => 3,
        ],
        11 => [
            'clientId' => 1108,
            'accessKey' => '8f5f5048-ef73-1e9d',
            'mid' => 902774304,
            'osmdestination' => 5,
            'costcenter' => 4,
        ]
    ],

    'wayfair' => [
        '82229' => [
            'supplier_id' => '55753',
            'client_id' => 'BWXoTVE6ZjisLkPZsbxDkg',
            'client_secret' => 'HTJT2Sy4u5O9C84NXGBj71PA0vt3qPtKOsjaIKaMxJ9i0lrr_nof34c__Nv0_esk0dW9YxyFIX6z7eA9TDTANA',
        ],
        '82194' => [
            'supplier_id' => '83152',
            'client_id' => 'ldvQqtHGiL9oA0_Eq_ablg',
            'client_secret' => 'VKQjgZmMKT3eMCnR4dTUjYt-qz_jM3uGJrE4sAjLCgHvw1npffwOulEth3UoapkoV8dw5wVq_X87CSk3tsDE-A',
        ],
        '81909' => [
            'supplier_id' => '46219',
            'client_id' => 't4exJvVaWCss1lJyRQF-vQ',
            'client_secret' => 'EHFrCiuIWR4pVk7OQusrVZwfBClCHC2xjtgj343Dr5PFtdttVNr8gZcDPFes8G9Ai8v3OoF2LnBRjxeXz4yQoA',
        ],
        '82124' => [
            'supplier_id' => '62616',
            // sandbox
            // 'client_id' => 'VN3SkrC4cSt0Vhccdr-eGg',
            // 'client_secret' => '5noSbvY69LKJt76uVT8jzPc2uEJO4ni3bc3YsWXu9IseY8nZft4QzPftSEsYQy1oVSpzQZAiK3W6o9MVVbH1rQ',
            // production
            'client_id' => 'mB_QF-IGlk8U7cVuqrq1Cg',
            'client_secret' => '1LVR0JQFIUsQj7fEQLY3s8MBu2C13Wmz3rcgiFBOoTm0mGoJyEcC3oOpw5YEW8C8_eMwz-Dhkg3LU9ACxOoH0w',
        ],
        '82158' => [
            'supplier_id' => '78970',
            // sandbox
            // 'client_id' => 'm-Kwa_faUG8i5gHaI5CDw',
            // 'client_secret' => '5wdIZi2nErE9LN6MmGkjRpclm6SXXfgMk0aNhx9v5txhyamHoRKMq23Ni3eES7gkqHi5ocxqzyswGGAH1ldtUw',
            // production
            'client_id' => '6EXq2CyWhbJ0h1tPh58s-Q',
            'client_secret' => 'NzI_V0KkJMWKiFFkL9bDhoBo1lMi6Ar3ABwLUv4kQ5qo0ja7Dm9JfyozKjVTTPdrZA_-4_9wGSqOMW3hpXfJEg',
        ]
    ],

    'robot' => [
        'server_uri' => env('ROBOT_URI', 'https://###.locusrobotics.com:50001/'),
        'basic_token' => env('ROBOT_BASIC_TOKEN', 'TWNrQ999dG46cHBqM3lmKnE3Slg2YTM4UQ=='),
        'api_for_robot_token' => env('API_FOR_ROBOT_TOKEN', 'bG9jdXM6IXBHM3pfKTUqREFYbnJ1Rl0wRkY='),
        'api_for_robot_token_old' => env('API_FOR_ROBOT_TOKEN_OLD', ''),
    ],

    'geometry' => [
        //几何智造对外开放接口固定token
        'api_for_token' => (function () {
            return json_decode(env('GEOMETRY_API_TOKENS', '[]'), true) ?: [
                '3f7b2e8a4c6d1f9b5e9c8b3d2f1g7h4b4d8f2g6h1j9k7a3b9c5d1e8f',
                '7a3b9c5d1e8f2b6c8d4e1f9g5a4b2c6d8e1f7g9h3i5j8k2l4m6n8o1p',
                'b5e9c8b3d2f1g7h4b4d8f2g6h1j9k7a3b9c5d1e8f3f7b2e8a4c6d1f9b',
                '4b4d8f2g6h1j9k7a3b9c5d1e8f3f7b2e8a4c6d1f9b5e9c8b3d2f1g7h',
                '1j9k7a3b9c5d1e8f3f7b2e8a4c6d1f9b5e9c8b3d2f1g7h4b4d8f2g6h'
            ];
        })(),
        'api_for_type' => [
            'updateCommodities',//更新产品测量数据
            'scanOutboundOrder',//扫码出库
        ]
    ],
];
