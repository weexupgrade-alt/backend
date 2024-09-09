<?php

namespace App\Jobs\Temu\Log;

use App\Helper;
use App\Services\SnowflakeService;

trait LogService
{
    /**
     * @desc 保存推送成功日志
     * @param array $request
     * @param array $response
     * @param array $append
     * @param string $pushType
     * @param string $host
     * @param string $temuHost
     */
    public function saveSuccessLog(array $request, array $response, array $append, string $pushType, string $host, string $temuHost): void
    {
        Helper::writeLog('zipto_push_temu_success', [
            'push_type' => $pushType,
            'host' => $host,
            'origin_host' => $temuHost,
            'append' => $append,
            'request' => $request,
            'response' => $response,
            'push_id' => SnowflakeService::getInstance()->getRequestId()
        ]);
    }


    /**
     * @desc 保存推送失败日志
     * @param array $message
     */
    public function saveFailLog(array $message): void
    {
        Helper::writeLog('zipto_push_temu_fail', $message, 'error');
    }


    /**
     * @desc 保存推送错误日志
     * @param array $message
     */
    public function saveErrorLog(array $message): void
    {
        Helper::writeLog('zipto_push_temu_error', $message, 'error');
    }


    /**
     * @desc 保存异步确认小包订单警告日志
     * @param $content
     */
    public function saveConfirmWarn($content): void
    {
        Helper::writeLog('zipto_confirm_warn', [
            'append' => ['push_id' => SnowflakeService::getInstance()->getRequestId()],
            'content' => $content,
        ], 'warning');
    }
}
