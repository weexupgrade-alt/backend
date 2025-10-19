<?php

namespace App\Services\Business\Notify;

use App\Helper;
use App\Services\Global\SnowflakeService;
use App\Services\Internal\Notify\Feishu;
use Illuminate\Http\Client\ConnectionException;
use Throwable;

class SfNotify extends NotifyServer
{
    // @codingStandardsIgnoreLine
    protected static string $pushError = '【sf-zipto推送变更信息异常】';
    // @codingStandardsIgnoreLine
    protected static string $confirmWarn = '【sf-zipto异步确认订单异常】';


    /**
     * @desc 发送推送异常通知
     *
     * @param                  $content
     * @param  Throwable       $e
     * @param  string          $level
     *
     * @return void
     */
    public static function pushError($content, Throwable $e, string $level = Feishu::LEVEL_ERROR): void
    {
        $msg = self::$pushError . "\n" . $content;
        self::sendInfo($msg, [$e instanceof ConnectionException ? Feishu::TAG_SF_ZIPTO_PUSH_TIME_OUT : Feishu::TAG_SF_ZIPTO_PUSH], $level);
    }

    /**
     * @desc 发送顺丰出库单异步确认失败通知
     *
     * @param             $content
     * @param  Throwable  $e
     * @param  string     $pushType
     * @param  string     $level
     *
     * @return void
     */
    public static function sfConfirmWarn($content, Throwable $e, string $pushType, string $level = Feishu::LEVEL_WARN): void
    {
        // @codingStandardsIgnoreLine
        $msg = self::$confirmWarn . "\n" . '推送类型：' . $pushType . "\n" . '请求数据：' . $content . "\n" . '请求id：' . SnowflakeService::getInstance()->getRequestId() . "\n" . '异常信息：' . $e->getMessage();
        if ($level == Feishu::LEVEL_CRITICAL) {
            // @codingStandardsIgnoreLine
            $msg .= "\n" . '异常堆栈：' . $e->getTraceAsString();
        }
        self::sendInfo($msg, [Feishu::TAG_SF_CONFIRM_WARN], $level);
        self::saveConfirmWarn($msg, $pushType);
    }


    /**
     * @desc 保存异步确认顺丰订单警告日志
     *
     * @param  string  $content
     * @param  string  $pushType
     */
    public static function saveConfirmWarn(string $content, string $pushType): void
    {
        Helper::writeLog('sf-zipto-confirm-warn', [
            'append'  => ['push_id' => SnowflakeService::getInstance()->getRequestId(), 'push_type' => $pushType],
            'content' => $content,
        ], 'warning');
    }
}
