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


    /**
     * @desc 发送正常请求响应异常通知
     * @param $content
     * @return void
     */
    public static function responseError($content): void
    {
        $msg = self::$responseError . "\n" . $content . "\n" . '请求id为：' . SnowflakeService::getInstance()->getRequestId();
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
        $msg = self::$pushError . "\n" . $content . "\n" . '推送id为：' . SnowflakeService::getInstance()->getRequestId();
        self::sendInfo($msg, [Feishu::TAG_TEMU_RESPONSE], Feishu::LEVEL_ERROR);
    }
}
