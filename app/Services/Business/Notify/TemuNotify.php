<?php

namespace App\Services\Business\Notify;

use App\Helper;
use App\Services\Global\SnowflakeService;
use App\Services\Internal\Notify\Feishu;
use Illuminate\Http\Client\ConnectionException;
use Throwable;

// @codingStandardsIgnoreStart
class TemuNotify extends NotifyServer
{
    // temu请求我们的接口 -> 返回异常
    protected static string $responseError = '【Temu-zipto响应temu请求异常】';

    // 我们请求temu接口 -> 异常
    protected static string $pushError = '【Temu-zipto推送变更信息异常】';

    // temu 异步确认订单失败
    protected static string $confirmWarn = '【Temu-zipto异步确认订单异常】';

    // temu 统计推送
    protected static string $statistics = '【Temu-每日统计推送】';

    // temu 管理员删除订单通知
    protected static string $deleteOrderWarn = '【Temu-zipto管理员异步删除订单通知】';

    // temu 异步申请scanForm异常
    protected static string $scanFormApplyWarn = '【Temu-zipto异步申请scanForm异常】';
    // temu 异步下载scanForm异常
    protected static string $scanFormQueryWarn = '【Temu-zipto异步下载scanForm异常】';

    /**
     * @desc 发送正常请求响应异常通知
     *
     * @param  string     $content
     * @param  Throwable  $e
     * @param  string     $level  错误等级
     *
     * @return void
     */
    public static function responseError(string $content, Throwable $e, string $level = Feishu::LEVEL_ERROR): void
    {
        $msg = self::$responseError . "\n" . '异常信息：' . $content . "\n" . '请求id：' . SnowflakeService::getInstance()->getRequestId() . "\n" . '异常信息：' . $e->getMessage() . "\n" . '异常堆栈：' . $e->getTraceAsString();
        self::sendInfo($msg, [Feishu::TAG_TEMU_ZIPTO_RESPONSE], $level);
        self::saveResError($msg);
    }

    /**
     * @desc 存储一份异常信息到日志
     * zipto_response_error
     *
     * @param $content
     *
     * @return void
     */
    public static function saveResError($content): void
    {
        Helper::writeLog('temu_zipto_response_error', [
            'append'  => [
                'request_id' => SnowflakeService::getInstance()->getRequestId(),
            ],
            'content' => $content,
        ], 'error');
    }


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
        self::sendInfo($msg, [$e instanceof ConnectionException ? Feishu::TAG_TEMU_ZIPTO_PUSH_TIME_OUT : Feishu::TAG_TEMU_ZIPTO_PUSH], $level);
    }

    /**
     * @desc 发送小包出库单异步确认失败通知
     *
     * @param             $content
     * @param  Throwable  $e
     * @param  string     $pushType
     * @param  string     $level
     *
     * @return void
     */
    public static function temuConfirmWarn($content, Throwable $e, string $pushType, string $level = Feishu::LEVEL_WARN): void
    {
        $msg = self::$confirmWarn . "\n" . '推送类型：' . $pushType . "\n" . '请求数据：' . $content . "\n" . '请求id：' . SnowflakeService::getInstance()->getRequestId() . "\n" . '异常信息：' . $e->getMessage();
        if ($level == Feishu::LEVEL_CRITICAL) {
            $msg .= "\n" . '异常堆栈：' . $e->getTraceAsString();
        }
        self::sendInfo($msg, [Feishu::TAG_TEMU_CONFIRM_WARN], $level);
        self::saveConfirmWarn($msg, $pushType);
    }

    /**
     * @desc 保存异步确认小包订单警告日志
     *
     * @param  string  $content
     * @param  string  $pushType
     */
    public static function saveConfirmWarn(string $content, string $pushType): void
    {
        Helper::writeLog('temu_zipto_confirm_warn', [
            'append'  => ['push_id' => SnowflakeService::getInstance()->getRequestId(), 'push_type' => $pushType],
            'content' => $content,
        ], 'warning');
    }


    /**
     * @desc 管理员删除temu订单通知
     *
     * @param             $content
     * @param  Throwable  $e
     * @param  string     $pushType
     * @param  string     $level
     *
     * @return void
     */
    public static function temuDeleteOrderWarn($content, Throwable $e, string $pushType, string $level = Feishu::LEVEL_WARN): void
    {
        $msg = self::$deleteOrderWarn . "\n" . '推送类型：' . $pushType . "\n" . '请求数据：' . $content . "\n" . '请求id：' . SnowflakeService::getInstance()->getRequestId() . "\n" . '异常信息：' . $e->getMessage();
        if ($level == Feishu::LEVEL_CRITICAL) {
            $msg .= "\n" . '异常堆栈：' . $e->getTraceAsString();
        }
        self::sendInfo($msg, [Feishu::TAG_TEMU_ADMIN_DELETE_ORDER_WARN], $level);
        self::saveDeleteOrderWarn($msg, $pushType);
    }

    /**
     * @desc 保存管理员删除temu订单通知
     *
     * @param  string  $content
     * @param  string  $pushType
     */
    public static function saveDeleteOrderWarn(string $content, string $pushType): void
    {
        Helper::writeLog('temu_zipto_admin_delete_order_warn', [
            'append'  => ['push_id' => SnowflakeService::getInstance()->getRequestId(), 'push_type' => $pushType],
            'content' => $content,
        ], 'warning');
    }

    /**
     * @desc 发送统计推送
     *
     * @param  string  $content
     * @param  string  $log
     *
     * @return void
     */
    public static function statisticsPush(string $content, string $log): void
    {
        $msg = self::$statistics . "\n" . $content . "\n" . '日志详情id：' . SnowflakeService::getInstance()->getRequestId();
        self::sendInfo($msg, [Feishu::TAG_TEMU_STATISTICS], Feishu::LEVEL_INFO);
        $logSave = self::$statistics . "\n" . $log . "\n" . '日志详情id：' . SnowflakeService::getInstance()->getRequestId();
        self::saveStatistics($logSave);
    }

    /**
     * @desc 保存统计推送日志
     *
     * @param  string  $content
     *
     * @return void
     */
    public static function saveStatistics(string $content): void
    {
        Helper::writeLog('temu_statistics', [
            'append'  => ['id' => SnowflakeService::getInstance()->getRequestId()],
            'content' => $content,
        ]);
    }


    /**
     * @desc 发送异步申请ScanForm异常通知
     *
     * @param             $content
     * @param  Throwable  $e
     * @param  string     $pushType
     * @param  string     $level
     *
     * @return void
     */
    public static function temuScanFormApplyWarn($content, Throwable $e, string $pushType, string $level = Feishu::LEVEL_WARN): void
    {
        $msg = self::$scanFormApplyWarn . "\n" . '推送类型：' . $pushType . "\n" . '请求数据：' . $content . "\n" . '请求id：' . SnowflakeService::getInstance()->getRequestId() . "\n" . '异常信息：' . $e->getMessage();
        if ($level == Feishu::LEVEL_CRITICAL) {
            $msg .= "\n" . '异常堆栈：' . $e->getTraceAsString();
        }
        self::sendInfo($msg, [Feishu::TAG_TEMU_SCAN_FORM_APPLY_WARN], $level);
    }

    /**
     * @desc 发送异步申请ScanForm异常通知
     *
     * @param             $content
     * @param  Throwable  $e
     * @param  string     $pushType
     * @param  string     $level
     *
     * @return void
     */
    public static function temuScanFormQueryWarn($content, Throwable $e, string $pushType, string $level = Feishu::LEVEL_WARN): void
    {
        $msg = self::$scanFormQueryWarn . "\n" . '推送类型：' . $pushType . "\n" . '请求数据：' . $content . "\n" . '请求id：' . SnowflakeService::getInstance()->getRequestId() . "\n" . '异常信息：' . $e->getMessage();
        if ($level == Feishu::LEVEL_CRITICAL) {
            $msg .= "\n" . '异常堆栈：' . $e->getTraceAsString();
        }
        self::sendInfo($msg, [Feishu::TAG_TEMU_SCAN_FORM_QUERY_WARN], $level);
    }
}
// @codingStandardsIgnoreEnd
