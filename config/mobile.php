<?php

/**
 * 存放移动端相关配置
 */

return [
    "encryption" => [
        'key' => 'QAGSw76XqTYdf43jdm5aJVun6xrFQ3vc',
        'algo' => 'sha256'
    ],
    'webhook' => ['secret' => 'eUnD73FArmzxpFoLnuktJW9s4Z8S5D42'],
    "releases" => [
        'latest' => [
            "version" => "1.0.1",
            "download_url" => "https://github.com/zipto/mobile-app-rn/releases/download/v1.0.1/ziptoPadApp-1.0.1.apk"
        ],
        'history' => [
            "version" => "1.0.0",
            "download_url" => "https://github.com/zipto/mobile-app-rn/releases/download/v1.0.0/ziptoPadApp-1.0.0.apk"
        ],
    ],
];
