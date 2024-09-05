<?php

namespace App\Services\Notify;

use App\Helper;
use App\Services\SnowflakeService;

class TemuNotify extends NotifyServer
{
    // temu请求我们的接口 -> 返回异常
    protected static string $responseError = '【TemuResponseError】';

    // 我们请求temu接口 -> 异常
    protected static string $pushError = '【TemuPushError】';

    // temu 异步确认订单失败
    protected static string $confirmWarn = '【TemuConfirmWarn】';


    /**
     * @desc 发送正常请求响应异常通知
     * @param $content
     * @return void
     */
    public static function responseError($content): void
    {
        $msg = self::$responseError . "\n" . '异常信息：' . $content . "\n" . '请求id：' . SnowflakeService::getInstance()->getRequestId();
        self::sendInfo($msg, [Feishu::TAG_TEMU], Feishu::LEVEL_ERROR);
        self::saveResError($content);
    }

    /**
     * @desc 存储一份异常信息到日志
     * zipto_response_error
     * @param $content
     * @return void
     */
    public static function saveResError($content): void
    {
        Helper::writeLog('zipto_response_error', [
            'append' => [
                'request_id' => SnowflakeService::getInstance()->getRequestId(),
            ],
            'content' => $content,
        ], 'error');
    }



    /**
     * @desc 发送推送异常通知
     * @param $content
     * @return void
     */
    public static function pushError($content): void
    {
        $msg = self::$pushError . "\n" . $content;
        self::sendInfo($msg, [Feishu::TAG_TEMU_RESPONSE], Feishu::LEVEL_ERROR);
    }

    /**
     * @desc 发送小包出库单异步确认失败通知
     * @param $content
     * @return void
     */
    public static function temuConfirmWarn($content): void
    {
        $msg = self::$confirmWarn . "\n" . $content;
        self::sendInfo($msg, [Feishu::TAG_TEMU_CONFIRM_WARN], Feishu::LEVEL_WARN);
    }
}
