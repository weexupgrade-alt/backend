<?php

namespace App\Services\Business\Notify;

use App\Helper;
use App\Services\Global\SnowflakeService;
use App\Services\Internal\Notify\Feishu;
use Illuminate\Http\Client\ConnectionException;
use Throwable;

// @codingStandardsIgnoreStart
class SfNotify extends NotifyServer
{
    protected static string $pushError = '【sf-zipto推送变更信息异常】';
    protected static string $confirmWarn = '【sf-zipto异步确认订单异常】';
    protected static string $putAwayError = '【sf-zipto推送上架单异常】';
    protected static string $deleteOrderWarn = '【sf-zipto管理员异步删除订单通知】';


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
     * @desc 发送顺丰上架单推送异常通知
     *
     * @param             $entityId
     * @param  Throwable  $e
     * @param  string     $level
     *
     * @return void
     */
    public static function putAwayError($entityId, Throwable $e, string $level = Feishu::LEVEL_ERROR): void
    {
        $msg = self::$putAwayError . "\n" . '推送上架单异常，请及时处理！入库单号：entryId' . $entityId . ',原因:' . $e->getMessage();
        self::sendInfo($msg, [Feishu::TAG_SF_ZIPTO_PUT_AWAY], Feishu::LEVEL_ERROR);
    }


    /**
     * @desc 管理员删除sf订单通知
     *
     * @param             $content
     * @param  Throwable  $e
     * @param  string     $pushType
     * @param  string     $level
     *
     * @return void
     */
    public static function sfDeleteOrderWarn($content, Throwable $e, string $pushType, string $level = Feishu::LEVEL_WARN): void
    {
        $msg = self::$deleteOrderWarn . "\n" . '推送类型：' . $pushType . "\n" . '请求数据：' . $content . "\n" . '请求id：' . SnowflakeService::getInstance()->getRequestId() . "\n" . '异常信息：' . $e->getMessage();
        if ($level == Feishu::LEVEL_CRITICAL) {
            $msg .= "\n" . '异常堆栈：' . $e->getTraceAsString();
        }
        self::sendInfo($msg, [Feishu::TAG_SF], $level);
        self::saveDeleteOrderWarn($msg, $pushType);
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
        $msg = self::$confirmWarn . "\n" . '推送类型：' . $pushType . "\n" . '请求数据：' . $content . "\n" . '请求id：' . SnowflakeService::getInstance()->getRequestId() . "\n" . '异常信息：' . $e->getMessage();
        if ($level == Feishu::LEVEL_CRITICAL) {
            $msg .= "\n" . '异常堆栈：' . $e->getTraceAsString();
        }
        self::sendInfo($msg, [Feishu::TAG_SF_CONFIRM_WARN], $level);
        self::saveConfirmWarn($msg, $pushType);
    }


    /**
     * @desc 保存管理员删除sf订单通知
     *
     * @param  string  $content
     * @param  string  $pushType
     */
    public static function saveDeleteOrderWarn(string $content, string $pushType): void
    {
        Helper::writeLog('sf-zipto-admin-delete-order-warn', [
            'append'  => ['push_id' => SnowflakeService::getInstance()->getRequestId(), 'push_type' => $pushType],
            'content' => $content,
        ], 'warning');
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
// @codingStandardsIgnoreEnd