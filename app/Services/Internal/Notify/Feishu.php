<?php

namespace App\Services\Internal\Notify;

use App\Helper;
use App\Services\Internal\Sender\SenderService;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ClientException;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class Feishu
{
    public const APP_ID = "cli_9f868a75e46c500e";
    public const APP_SECRET = "WlNzJE0jEL0QULbaUyRdhb1zEUmh77r8";

    public const FEISHU_TOKEN_KEY = "feishu_access_token";

    public const LEVEL_DEBUG = "debug";
    public const LEVEL_INFO = "info";
    public const LEVEL_WARN = "warn";
    public const LEVEL_ERROR = "error";
    public const LEVEL_CRITICAL = "critical";

    public const TAG_OSS_PATH = "oss_wrong_path_warn";
    public const TAG_TIMEOUT = "timeout";
    public const TAG_EXCEPTION = "exception";
    public const TAG_CHARGE = 'charge';
    // @codingStandardsIgnoreLine
    public const TAG_TEMU_SCAN_FORM_APPLY_WARN = 'TEMU-zipto-ScanForm申请异常';
    // @codingStandardsIgnoreLine
    public const TAG_TEMU_SCAN_FORM_QUERY_WARN = 'TEMU-zipto-ScanForm下载异常';
    // @codingStandardsIgnoreLine
    public const TAG_TEMU_ZIPTO_RESPONSE = 'TEMU-temu请求zipto响应异常';
    // @codingStandardsIgnoreLine
    public const TAG_TEMU_ZIPTO_PUSH = 'TEMU-zipto推送temu错误';
    // @codingStandardsIgnoreLine
    public const TAG_TEMU_ZIPTO_PUSH_TIME_OUT = 'TEMU-zipto推送temu错误-网络超时';
    // @codingStandardsIgnoreLine
    public const TAG_TEMU_CONFIRM_WARN = 'TEMU-zipto异步确认订单失败';
    // @codingStandardsIgnoreLine
    public const TAG_TEMU_ADMIN_DELETE_ORDER_WARN = 'TEMU-管理员删除订单通知';
    // @codingStandardsIgnoreLine
    public const TAG_TEMU_STATISTICS = 'TEMU-统计推送';
    public const TAG_TIKTOK = 'TIKTOK';
    public const TAG_SF = 'SF';
    // @codingStandardsIgnoreLine
    public const TAG_SF_ZIPTO_PUSH = 'SF-zipto推送顺丰错误';
    // @codingStandardsIgnoreLine
    public const TAG_SF_ZIPTO_PUSH_TIME_OUT = 'SF-zipto推送顺丰错误-网络超时';
    // @codingStandardsIgnoreLine
    public const TAG_SF_ZIPTO_PUT_AWAY = 'SF-zipto推送上架单错误';
    // @codingStandardsIgnoreLine
    public const TAG_SF_CONFIRM_WARN = 'SF-zipto异步确认订单失败';
    public const TAG_USER = 'user';
    public const TAG_OUTBOUND_ORDER = 'outbound_order';
    public const TAG_WATERMARK = 'watermark';
    public const TAG_BULK_OUTBOUND_ORDER = 'bulk_outbound_order';
    public const TAG_STORAGE = 'storage';

    public const TAG_ASYNC = 'async';
    public const TAG_ALIYUN = 'aliyun';
    public const TAG_RECHARGE = 'recharge';
    public const TAG_SIGN = 'sign';
    public const TAG_AUTH = 'auth';
    public const TAG_ROUTE = 'route';
    public const TAG_ROBOT = 'robot';
    public const TAG_SYSTEM = 'system';
    public const TAG_HYBRID_PICKING = 'hybrid_picking'; // 混合拣货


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
            $from = App::environment();
            switch (App::environment()) {
                case "production":
                    $from = 'Production';
                    break;
                case "develop":
                    $from = 'Staging';
                    break;
                case "grey":
                    $from = 'Grey';
                    break;
            }
            $workId = config("snowflake.worker_id");
            $datacenterId = config("snowflake.datacenter_id");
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
            ];

            $sender = app(SenderService::class);
            $sender->feishu($data);
            Helper::writeLog('feishu_notify', "sender-service : " . json_encode($data));
        } catch (\Exception $exception) {
            $message = $exception->getMessage();
            Log::info("Send notify error: {$message}");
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
