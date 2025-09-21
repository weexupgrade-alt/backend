<?php

namespace App\Jobs\SfExpress\Log;

use App\Helper;
use App\Models\SfExpress\SfPushErrorLog;
use App\Models\SfExpress\SfPushSuccessLog;
use App\Services\Business\ThirdpartyLogicServices\Service\Temu\Tools\TemuTools;

trait SfLogService
{
    /**
     * @desc 保存推送成功日志
     *
     * @param  array   $request
     * @param  array   $response
     * @param  array   $append
     * @param  string  $pushType
     * @param  string  $host
     * @param  string  $temuHost
     */
    public function saveSuccessLog(array $request, array $response, array $append, string $pushType, string $host, string $temuHost): void
    {
        $pushId = TemuTools::makeUniqueJobId();
        Helper::writeLog('sf-zipto-push_success', [
            'push_type'   => $pushType,
            'host'        => $host,
            'origin_host' => $temuHost,
            'append'      => $append,
            'request'     => $request,
            'response'    => $response,
            'push_id'     => $pushId
        ]);
        $this->saveDbSuccessLog($request, $response, $append, $pushType, $host, $temuHost, $pushId);
    }


    /**
     * @desc 保存推送失败日志
     *
     * @param  array  $message
     */
    public function saveFailLog(array $message): void
    {
        Helper::writeLog('sf-zipto-push-fail', $message, 'error');
        $this->saveDbErrorLog($message, 'fail');
    }

    /**
     * @desc 保存推送逻辑错误日志
     *
     * @param  array  $message
     */
    public function saveLogicError(array $message): void
    {
        Helper::writeLog('sf-zipto-push-logic-error', $message, 'error');
        $this->saveDbErrorLog($message, 'logic_error');
    }


    /**
     * @desc 保存推送错误日志
     *
     * @param  array  $message
     */
    public function saveErrorLog(array $message): void
    {
        Helper::writeLog('sf-zipto-push-error', $message, 'error');
        $this->saveDbErrorLog($message, 'error');
    }


    /**
     * @desc 保存推送错误日志到数据库
     *
     * @param  array   $message
     * @param  string  $level
     */
    private function saveDbErrorLog(array $message, string $level): void
    {
        SfPushErrorLog::create([
            'user_id'         => $message['append']['user_id'] ?? 0,
            'sf_company_code' => $message['append']['sf_company_code'] ?? '',
            'push_type'       => $message['push_type'],
            'host'            => $message['host'],
            'origin_host'     => $message['origin_host'],
            'append'          => $message['append'],
            'request'         => $message['request'],
            'request_xml'     => $message['request']['logistics_interface'] ?? '',
            'response'        => $message['response'],
            'push_id'         => $message['push_id'],
            'level'           => $level,
            'state'           => SfPushErrorLog::STATE_UNTREATED
        ]);
    }

    /**
     * @desc 保存推送成功日志到数据库
     *
     * @param  array   $request
     * @param  array   $response
     * @param  array   $append
     * @param  string  $pushType
     * @param  string  $host
     * @param  string  $temuHost
     * @param  string  $pushId
     */
    private function saveDbSuccessLog(array $request, array $response, array $append, string $pushType, string $host, string $temuHost, string $pushId): void
    {
        SfPushSuccessLog::create([
            'user_id'         => $append['user_id'] ?? 0,
            'sf_company_code' => $append['sf_company_code'] ?? '',
            'push_type'       => $pushType,
            'host'            => $host,
            'origin_host'     => $temuHost,
            'append'          => $append,
            'request'         => $request,
            'response'        => $response,
            'request_xml'     => $request['logistics_interface'] ?? '',
            'push_id'         => $pushId
        ]);
    }
}
