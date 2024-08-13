<?php

namespace App\Jobs\Temu\Log;

use App\Helper;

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
            'response' => $response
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
        Helper::writeLog('zipto_push_temu_error', [
            'push_type' => $pushType,
            'host' => $host,
            'append' => $append,
            'request' => $request,
            'response' => $response
        ], 'error');
    }
}
