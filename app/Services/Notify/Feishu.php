<?php

namespace App\Services\Notify;

use App\Helper;
use App\Services\Sender\SenderService;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ClientException;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Cache;

class Feishu
{
    public const APP_ID = "cli_9f868a75e46c500e";
    public const APP_SECRET = "WlNzJE0jEL0QULbaUyRdhb1zEUmh77r8";

    public const FEISHU_TOKEN_KEY = "feishu_access_token";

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

            Cache::put(static::FEISHU_TOKEN_KEY, $token, $data["expire"] / 60);
        }

        return [
            'Content-Type' => 'application/json; charset=utf-8',
            'Authorization' => "Bearer {$token}"
        ];
    }


    public static function sendNotifyText($content, $level = 'info', $tags = [])
    {
        if (App::environment("local") || App::environment("testing")) {
            Helper::writeLog('debug', 'feishu |' . $content);
            return;
        }

        try {
            $from = Helper::isStaging() ? "Staging" : "Production";
            $workId = config("snowflake.worker_id");
            $datacenterId = config("snowflake.datacenter_id");

            $client = new Client([
                'base_uri' => 'https://open.feishu.cn/open-apis/'
            ]);

            $group_id = env('FEISHU_GROUP_ID');
            if (empty($group_id)) {
                return;
            }

            $data = [
                'json' => [
                    "receive_id" => $group_id,
                    "msg_type" => "post",
                    "level" => $level,
                    "tags" => $tags,
                    "content" => json_encode([
                        "zh_cn" => [
                            "title" => "{$workId}-{$datacenterId}" . $from . " Server Message",
                            "content" => [
                                [
                                    [
                                        "tag" => "text",
                                        "text" => $content,
                                    ]
                                ]
                            ]
                        ]
                    ])
                ],
                'query' => [
                    'receive_id_type' => 'chat_id'
                ],
                'headers' => static::getTokenHeader()
            ];

            $sender = app(SenderService::class);
            $sender->feishu($data);
            Helper::writeLog('feishu_notify', "sender-service : " . json_encode($data));


            $client->request(
                'POST',
                'im/v1/messages',
                $data
            );
        } catch (ClientException $exception) {
            $message = $exception->getMessage();
            $requestBody = json_encode($exception->getRequest());
            $responseBody = $exception->getResponse()->getBody();
            \Log::info("Send notify error: {$message}, Request: {$requestBody}, Response: {$responseBody}");
            return null;
        }
    }

    # 获取机器人应用在的群组id
    public static function getChatIds()
    {
        try {
            $client = new Client([
                'base_uri' => 'https://open.feishu.cn/open-apis/'
            ]);

            $response = $client->request(
                'GET',
                'im/v1/chats',
                [
                    'query' => [
                        'user_id_type' => 'open_id',
                    ],
                    'headers' => static::getTokenHeader()
                ]
            );
            $body = $response->getBody()->getContents();
            \App\Helper::writeLog('chats', $body);
            /**
             * @psalm-suppress ForbiddenCode
             */
            var_dump($body, $response->getStatusCode());
            exit;
        } catch (ClientException $exception) {
            var_dump($exception->getMessage());
            exit;
        }
    }
}
