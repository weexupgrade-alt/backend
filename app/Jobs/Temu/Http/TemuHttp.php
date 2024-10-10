<?php

namespace App\Jobs\Temu\Http;

use App\Services\Notify\TemuNotify;
use App\Services\SnowflakeService;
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
            $response = Http::timeout(3)
                ->retry(3, 100)
                ->withHeaders(['Content-Type' => 'application/json'])
                ->post($host, $request);

            $res = $response->json();
            // 判断响应结果
            if ($res['success'] && $res['result']['success']) {
                // 如果请求失败 会抛出异常 不会执行下面的代码
                $logResponse = [
                    'status' => $response->status(),
                    'body' => $response->body()
                ];
                // 记录下成功推送日志
                $this->saveSuccessLog($request, $logResponse, $logAppend, $pushType, $host, $temuHost);
                if ($pushType === config('temu.common_uri.token-info-push')) {
                    return ['success' => true, 'message' => 'success'];
                }
            } else {
                // 记录logic异常
                $message = [
                    'push_type' => $pushType,
                    'host' => $host,
                    'origin_host' => $temuHost,
                    'append' => $logAppend,
                    'request' => $request,
                    'response' => $res,
                    'push_id' => SnowflakeService::getInstance()->getRequestId()
                ];
                TemuNotify::pushError(json_encode($message));
                $this->saveLogicError($message);
                if ($pushType === config('temu.common_uri.token-info-push')) {
                    return ['success' => false, 'message' => 'logic error'];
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
                'push_id' => SnowflakeService::getInstance()->getRequestId()
            ];
            TemuNotify::pushError(json_encode($message));
            $this->saveErrorLog($message);
            if ($pushType === config('temu.common_uri.token-info-push')) {
                return ['success' => false, 'message' => $e->getMessage()];
            }
        } catch (\Illuminate\Http\Client\RequestException $e) {
            // 4xx 或 5xx 响应码 重试也失败
            $logResponse = [
                'status' => $e->response->status(),
                'body' => $e->response->body()
            ];
            $message = [
                'push_type' => $pushType,
                'host' => $host,
                'origin_host' => $temuHost,
                'append' => $logAppend,
                'request' => $request,
                'response' => $logResponse,
                'push_id' => SnowflakeService::getInstance()->getRequestId()
            ];
            TemuNotify::pushError(json_encode($message));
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
                'response' => ['error' => 'curl错误: ' . $e->getMessage()],
                'push_id' => SnowflakeService::getInstance()->getRequestId()
            ];
            TemuNotify::pushError(json_encode($message));
            $this->saveErrorLog($message);
            if ($pushType === config('temu.common_uri.token-info-push')) {
                return ['success' => false, 'message' => $e->getMessage()];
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
        if (config('temu.env') !== 'production') {
            $temuUrl = config('temu.test.us.url');
            $temuHost = $temuUrl;
            $host = config('temu.test.us.dispatch') . encrypt(urlencode($temuHost));
        } else {
            $temuUrl = config('temu.prod.us.url');
            $temuHost = $temuUrl;
            $host = config('temu.prod.us.dispatch') . encrypt(urlencode($temuHost));
        }
        return [
            'host' => $host,
            'temu_host' => $temuHost
        ];
    }
}
