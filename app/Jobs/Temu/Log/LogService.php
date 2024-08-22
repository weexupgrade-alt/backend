<?php

namespace App\Jobs\Temu\Log;

use App\Helper;
use App\Services\SnowflakeService;

abstract class LogService
{
    /**
     * @desc 保存推送成功日志
     * @param array $request
     * @param array $response
     * @param array $append
     * @param string $pushType
     * @param string $host
     */
    public function saveSuccessLog(array $request, array $response, array $append, string $pushType, string $host): void
    {
        Helper::writeLog('zipto_push_temu_success', [
            'push_type' => $pushType,
            'host' => $host,
            'append' => $append,
            'request' => $request,
            'response' => $response,
            'push_id' => SnowflakeService::getInstance()->getRequestId()
        ]);
    }

    /**
     * @desc 保存推送失败日志
     * @param array $request
     * @param array $response
     * @param array $append
     * @param string $pushType
     * @param string $host
     */
    public function saveFailLog(array $request, array $response, array $append, string $pushType, string $host): void
    {
        Helper::writeLog('zipto_push_temu_fail', [
            'push_type' => $pushType,
            'host' => $host,
            'append' => $append,
            'request' => $request,
            'response' => $response,
            'push_id' => SnowflakeService::getInstance()->getRequestId()
        ], 'error');
    }

    public function saveErrorLog(array $request, array $response, array $append, string $pushType, string $host): void
    {
        Helper::writeLog('zipto_push_temu_error', [
            'push_type' => $pushType,
            'host' => $host,
            'append' => $append,
            'request' => $request,
            'response' => $response,
            'push_id' => SnowflakeService::getInstance()->getRequestId()
        ], 'error');
    }
}
