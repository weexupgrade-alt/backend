<?php

namespace App\Jobs\Temu\Http;

use App\Helper;
use App\Exceptions\LogicException;
use App\Services\Business\Notify\TemuNotify;
use App\Services\Business\ThirdpartyLogicServices\Service\Temu\Tools\TemuTools;
use App\Services\Internal\Notify\Feishu;
use Illuminate\Support\Facades\Http;

trait TemuHttp
{
    /**
     * @desc 发起推送请求
     * @param array $request
     * @param array $logAppend
     * @param string $pushType
     * @return array|null
     */
    public function sendRequest(array $request, array $logAppend, string $pushType): ?array
    {
        $hostArr = $this->getHost();
        $host = $hostArr['host'];
        $temuHost = $hostArr['temu_host'];

        try {
            $uuid = Helper::getCurrentRequestUUidAndUserAndRoleName()['uuid'] ?? '';
            if (is_object($uuid)) {
                $uuid = $uuid->toString();
            }
            $response = Http::timeout(20)
                ->retry(3, 1000)
                ->withHeaders([
                    'Content-Type' => 'application/json',
                    'z-request-id' => $uuid,
                ])
                ->post($host, $request);

            $res = $response->json();
            // 特殊处理一下 token-info-push 和 outbound-order-info-push 接口 只用判断外层的success
            $empty_result_arr = [
                config('temu.common_uri.token-info-push'),
                config('temu.common_uri.outbound-order-info-push'),
                'bulk.' . config('temu.common_uri.outbound-order-info-push'),
            ];
            if (in_array($pushType, $empty_result_arr) && $res['success']) {
                // 如果请求失败 会抛出异常 不会执行下面的代码
                $logResponse = [
                    'status' => $response->status(),
                    'body' => $response->json()
                ];
                // 记录下成功推送日志
                $this->saveSuccessLog($request, $logResponse, $logAppend, $pushType, $host, $temuHost);
                return ['success' => true, 'message' => 'success'];
            } elseif ($res['success'] && $res['result']['success']) {
                // 如果请求失败 会抛出异常 不会执行下面的代码
                $logResponse = [
                    'status' => $response->status(),
                    'body' => $response->json()
                ];
                // 记录下成功推送日志
                $this->saveSuccessLog($request, $logResponse, $logAppend, $pushType, $host, $temuHost);
            } else {
                // 记录logic异常
                $message = [
                    'push_type' => $pushType,
                    'host' => $host,
                    'origin_host' => $temuHost,
                    'append' => $logAppend,
                    'request' => $request,
                    'response' => $res,
                    'push_id' => TemuTools::makeUniqueJobId()
                ];
                TemuNotify::pushError(json_encode($message, JSON_UNESCAPED_UNICODE), new LogicException('logic error'), $this->getSendLevel($pushType, $request));
                $this->saveLogicError($message);
                if ($pushType === config('temu.common_uri.token-info-push')) {
                    // 特殊处理一下建联接口
                    if ($res['errorCode'] == 7000000 && $res['errorMsg'] == 'BUSINESS_SERVICE_ERROR') {
                        return ['success' => false, 'message' => '建联ticket已过期, 请返回Temu重新操作'];
                    }
                    return ['success' => false, 'message' => $res['errorMsg'] ?? 'logic error'];
                }
            }
        } catch (\Illuminate\Http\Client\ConnectionException $e) {
            $message = [
                'push_type' => $pushType,
                'host' => $host,
                'origin_host' => $temuHost,
                'append' => $logAppend,
                'request' => $request,
                'response' => ['error' => 'http链接错误: ' . $e->getMessage()],
                'push_id' => TemuTools::makeUniqueJobId()
            ];
            TemuNotify::pushError(json_encode($message, JSON_UNESCAPED_UNICODE), $e, $this->getSendLevel($pushType, $request));
            $this->saveErrorLog($message);
            if ($pushType === config('temu.common_uri.token-info-push')) {
                return ['success' => false, 'message' => $e->getMessage()];
            }
        } catch (\Illuminate\Http\Client\RequestException $e) {
            // 4xx 或 5xx 响应码 重试也失败
            $logResponse = [
                'status' => $e->response->status(),
                'body' => $e->response->json()
            ];
            $message = [
                'push_type' => $pushType,
                'host' => $host,
                'origin_host' => $temuHost,
                'append' => $logAppend,
                'request' => $request,
                'response' => $logResponse,
                'push_id' => TemuTools::makeUniqueJobId()
            ];
            TemuNotify::pushError(json_encode($message, JSON_UNESCAPED_UNICODE), $e, $this->getSendLevel($pushType, $request));
            $this->saveFailLog($message);
            if ($pushType === config('temu.common_uri.token-info-push')) {
                return ['success' => false, 'message' => $e->getMessage()];
            }
        } catch (\Exception $e) {
            // 其他错误 curl error
            $message = [
                'push_type' => $pushType,
                'host' => $host,
                'origin_host' => $temuHost,
                'append' => $logAppend,
                'request' => $request,
                'response' => ['error' => 'curl错误or代码异常: ' . $e->getTraceAsString()],
                'push_id' => TemuTools::makeUniqueJobId()
            ];
            TemuNotify::pushError(json_encode($message, JSON_UNESCAPED_UNICODE), $e, $this->getSendLevel($pushType, $request));
            $this->saveErrorLog($message);
            if ($pushType === config('temu.common_uri.token-info-push')) {
                return ['success' => false, 'message' => $e->getTraceAsString()];
            }
        }

        return null;
    }

    /**
     * @desc 获取host
     * @return array
     */
    private function getHost(): array
    {
        // 根据环境选择不同的url
        $env = config('temu.env');
        $testEnv = config('temu.test.environment_value_enum');
        $prodEnv = config('temu.prod.environment_value_enum');

        if (in_array($env, $testEnv)) {
            $temuUrl = config('temu.test.us.url');
            $dispatch = config('temu.test.us.dispatch');
        } elseif (in_array($env, $prodEnv)) {
            $temuUrl = config('temu.prod.us.url');
            $dispatch = config('temu.prod.us.dispatch');
        } else {
            // testing 环境不推送
            $temuUrl = '';
            $dispatch = '';
        }
        $temuHost = $temuUrl;
        $host = $dispatch . encrypt(urlencode($temuHost));

        return [
            'host' => $host,
            'temu_host' => $temuHost,
        ];
    }

    /**
     * @desc 获取推送级别
     * @param  string  $pushType
     * @param  array  $request
     * @return string
     */
    private function getSendLevel(string $pushType, array $request): string
    {
        if (
            $pushType === config('temu.common_uri.token-info-push')
            || $pushType === config('temu.common_uri.warehouse-inventory-change-push')
            || (
                in_array(
                    $pushType,
                    [
                        'bulk.' . config('temu.common_uri.order-status-change'),
                        config('temu.common_uri.order-status-change'),
                    ]
                )
                && $request['orderStatus'] == 30
            )
        ) {
            return Feishu::LEVEL_WARN;
        }

        return Feishu::LEVEL_ERROR;
    }
}
