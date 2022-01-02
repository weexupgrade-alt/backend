<?php

namespace App\Services\Notify;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\ClientException;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Cache;

class Feishu
{
    const APP_ID = "cli_9f868a75e46c500e";
    const APP_SECRET = "WlNzJE0jEL0QULbaUyRdhb1zEUmh77r8";

    const OPEN_ID = "ou_7a88d1abc860bf55305a91876e91f476";
    const USER_ID = "6bggcdgg";

    const ENCRYPT_KEY = "6e5KOToZmQg489LEjWQm1fmMkZZQsA2e";
    const VERIFY_TOKEN = "88RwE3oaLfahkL7GhVWAJhwqZETpKXSD";

    const FEISHU_TOKEN_KEY = "feishu_access_token";

    public function __construct()
    {
    }

    public static function getTokenHeader()
    {
        if (Cache::has(static::FEISHU_TOKEN_KEY)) {
            $token = Cache::get(static::FEISHU_TOKEN_KEY);
        } else {
            $client = new Client([
                'base_uri' => 'https://open.feishu.cn/open-apis/'
            ]);

            $response = $client->request(
                'POST',
                'auth/v3/tenant_access_token/internal/',
                [
                    // 'debug'=>true,
                    'json' => [
                        "app_id" => static::APP_ID,
                        "app_secret" => static::APP_SECRET
                    ]
                ]
            );

            $data = json_decode((string) $response->getBody(), true);
            $token = $data["tenant_access_token"];

            Cache::put(static::FEISHU_TOKEN_KEY, $token, $data["expire"]/60);
        }

        return [
            'Content-Type' => 'application/json; charset=utf-8',
            'Authorization' => "Bearer {$token}"
        ];
    }

    public static function sendNotifyText($content)
    {
        if (App::environment("local")){
            return ;
        }
        try {
            $client = new Client([
                'base_uri' => 'https://open.feishu.cn/open-apis/'
            ]);

            $client->request(
                'POST',
                'message/v4/send/',
                [
                    'json' => [
                        "open_id" => static::OPEN_ID,
                        "msg_type" => "text",
                        "content" => [
                            "text" => (string)$content
                        ],
                    ],
                    'headers' => static::getTokenHeader()
                ]
            );
        } catch (ClientException $exception) {
            $message = $exception->getMessage();
            $requestBody = json_encode($exception->getRequest());
            $responseBody = $exception->getResponse()->getBody();
            \Log::info("Send notify error: {$message}, Request: {$requestBody}, Response: {$responseBody}");
            return null;
        }
    }
}
