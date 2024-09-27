<?php

namespace App\Jobs\Temu\Log;

use App\Helper;
use App\Models\Temu\TemuQueryPushErrorLog;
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
        Helper::writeLog('temu_zipto_push_success', [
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
        Helper::writeLog('temu_zipto_push_fail', $message, 'error');
        $this->saveDbLog($message, 'fail');
    }

    /**
     * @desc 保存推送逻辑错误日志
     * @param array $message
     */
    public function saveLogicError(array $message): void
    {
        Helper::writeLog('temu_zipto_push_logic_error', $message, 'error');
        $this->saveDbLog($message, 'logic_error');
    }


    /**
     * @desc 保存推送错误日志
     * @param array $message
     */
    public function saveErrorLog(array $message): void
    {
        Helper::writeLog('temu_zipto_push_error', $message, 'error');
        $this->saveDbLog($message, 'error');
    }


    /**
     * @desc 保存异步确认小包订单警告日志
     * @param $content
     */
    public function saveConfirmWarn($content): void
    {
        Helper::writeLog('temu_zipto_confirm_warn', [
            'append' => ['push_id' => SnowflakeService::getInstance()->getRequestId()],
            'content' => $content,
        ], 'warning');
    }

    /**
     * @desc 保存推送错误日志到数据库
     * @param array $message
     * @param string $level
     */
    public function saveDbLog(array $message, string $level): void
    {
        TemuQueryPushErrorLog::create([
            'user_id' => $message['append']['user_id'] ?? 0,
            'push_type' => $message['push_type'],
            'host' => $message['host'],
            'origin_host' => $message['origin_host'],
            'append' => $message['append'],
            'request' => $message['request'],
            'response' => $message['response'],
            'push_id' => $message['push_id'],
            'level' => $level,
            'state' => TemuQueryPushErrorLog::STATE_UNTREATED
        ]);
    }
}
