<?php

namespace App\Jobs\Temu\Http;

use App\Helper;
use App\Exceptions\LogicException;
use App\Jobs\Temu\TimeOutRetry;
use App\Services\Business\Notify\TemuNotify;
use App\Services\Business\ThirdpartyLogicServices\Service\Temu\Tools\TemuTools;
use App\Services\Internal\Notify\Feishu;
use Carbon\Carbon;
use Exception;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

trait TemuHttp
{
    /**
     * @desc 发起推送请求
     *
     * @param  array   $request
     * @param  array   $logAppend
     * @param  string  $pushType
     *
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

            if (in_array($pushType, $this->getEmptyResultArr()) && $res['success']) {
                $this->logSuccess($response, $request, $logAppend, $pushType, $host, $temuHost);
                // 针对扫描表单申请和查询接口的特殊处理
                if (in_array($pushType, $this->getScanFormArr())) {
                    return ['success' => true, 'message' => 'success', 'data' => $res];
                }
                return ['success' => true, 'message' => 'success'];
            } elseif ($res['success'] && $res['result']['success']) {
                $this->logSuccess($response, $request, $logAppend, $pushType, $host, $temuHost);
            } else {
                return $this->handleLogicError($res, $request, $logAppend, $pushType, $host, $temuHost);
            }
        } catch (ConnectionException $e) {
            return $this->handleConnectionError($e, $request, $logAppend, $pushType, $host, $temuHost);
        } catch (RequestException $e) {
            return $this->handleRequestError($e, $request, $logAppend, $pushType, $host, $temuHost);
        } catch (Exception $e) {
            return $this->handleGeneralError($e, $request, $logAppend, $pushType, $host, $temuHost);
        }

        return null;
    }

    /**
     * @desc 记录成功日志
     *
     * @param  Response  $response
     * @param  array     $request
     * @param  array     $logAppend
     * @param  string    $pushType
     * @param  string    $host
     * @param  string    $temuHost
     */
    private function logSuccess(Response $response, array $request, array $logAppend, string $pushType, string $host, string $temuHost): void
    {
        $logResponse = [
            'status' => $response->status(),
            'body'   => $response->json(),
        ];
        $this->saveSuccessLog($request, $logResponse, $logAppend, $pushType, $host, $temuHost);
    }

    /**
     * @desc 处理逻辑错误
     *
     * @param          $res
     * @param  array   $request
     * @param  array   $logAppend
     * @param  string  $pushType
     * @param  string  $host
     * @param  string  $temuHost
     *
     * @return array|null
     */
    private function handleLogicError($res, array $request, array $logAppend, string $pushType, string $host, string $temuHost): ?array
    {
        $message = [
            'push_type'   => $pushType,
            'host'        => $host,
            'origin_host' => $temuHost,
            'append'      => $logAppend,
            'request'     => $request,
            'response'    => $res,
            'push_id'     => TemuTools::makeUniqueJobId(),
        ];
        TemuNotify::pushError(json_encode($message, JSON_UNESCAPED_UNICODE), new LogicException('logic error'), $this->getSendLevel($pushType, $request));
        $this->saveLogicError($message);


        if ($pushType === config('temu.common_uri.token-info-push')) {
            // 特殊处理一下建联接口
            if ($res['errorCode'] == 7000000 && $res['errorMsg'] == 'BUSINESS_SERVICE_ERROR') {
                // @codingStandardsIgnoreStart
                return ['success' => false, 'message' => '建联ticket已过期, 请返回Temu重新操作'];
            }
            return ['success' => false, 'message' => $res['errorMsg'] ?? 'logic error'];
        }

        // 针对扫描表单申请和查询接口的特殊处理
        if (in_array($pushType, $this->getScanFormArr())) {
            // 扫描表单申请和查询接口不需要返回结果
            return ['success' => false, 'message' => $res['errorMsg'] ?? 'logic error', 'data' => $res];
        }

        return null;
    }

    /**
     * @desc 处理连接错误
     *
     * @param  ConnectionException  $e
     * @param  array                $request
     * @param  array                $logAppend
     * @param  string               $pushType
     * @param  string               $host
     * @param  string               $temuHost
     *
     * @return array|null
     */
    private function handleConnectionError(ConnectionException $e, array $request, array $logAppend, string $pushType, string $host, string $temuHost): ?array
    {
        // @codingStandardsIgnoreStart
        $message = [
            'push_type'   => $pushType,
            'host'        => $host,
            'origin_host' => $temuHost,
            'append'      => $logAppend,
            'request'     => $request,
            'response'    => ['error' => 'http链接错误: ' . $e->getMessage()],
            'push_id'     => TemuTools::makeUniqueJobId(),
        ];
        TemuNotify::pushError(json_encode($message, JSON_UNESCAPED_UNICODE), $e, $this->getSendLevel($pushType, $request));
        $this->saveErrorLog($message);
        if ($pushType === config('temu.common_uri.token-info-push')) {
            return ['success' => false, 'message' => $e->getMessage()];
        }

        // 针对扫描表单申请和查询接口的特殊处理
        if (in_array($pushType, $this->getScanFormArr())) {
            return ['success' => false, 'message' => $e->getMessage(), 'data' => $message['response']];
        }

        TimeOutRetry::dispatch($message['push_id'], $pushType)->onQueue('temu:time-out-retry')->afterCommit()->delay(Carbon::now()->addMinutes(30));

        return null;
    }

    /**
     * @desc 处理请求错误
     *
     * @param  RequestException  $e
     * @param  array             $request
     * @param  array             $logAppend
     * @param  string            $pushType
     * @param  string            $host
     * @param  string            $temuHost
     *
     * @return array|null
     */
    private function handleRequestError(RequestException $e, array $request, array $logAppend, string $pushType, string $host, string $temuHost): ?array
    {
        $logResponse = [
            'status' => $e->response->status(),
            'body'   => $e->response->json(),
        ];
        $message = [
            'push_type'   => $pushType,
            'host'        => $host,
            'origin_host' => $temuHost,
            'append'      => $logAppend,
            'request'     => $request,
            'response'    => $logResponse,
            'push_id'     => TemuTools::makeUniqueJobId(),
        ];
        TemuNotify::pushError(json_encode($message, JSON_UNESCAPED_UNICODE), $e, $this->getSendLevel($pushType, $request));
        $this->saveFailLog($message);

        if ($pushType === config('temu.common_uri.token-info-push')) {
            return ['success' => false, 'message' => $e->getMessage()];
        }

        // 针对扫描表单申请和查询接口的特殊处理
        if (in_array($pushType, $this->getScanFormArr())) {
            // 扫描表单申请和查询接口不需要返回结果
            return ['success' => false, 'message' => $e->getMessage(), 'data' => $logResponse];
        }

        return null;
    }

    /**
     * @desc 处理通用错误
     *
     * @param  Exception  $e
     * @param  array      $request
     * @param  array      $logAppend
     * @param  string     $pushType
     * @param  string     $host
     * @param  string     $temuHost
     *
     * @return array|null
     */
    private function handleGeneralError(Exception $e, array $request, array $logAppend, string $pushType, string $host, string $temuHost): ?array
    {
        // @codingStandardsIgnoreStart
        $message = [
            'push_type'   => $pushType,
            'host'        => $host,
            'origin_host' => $temuHost,
            'append'      => $logAppend,
            'request'     => $request,
            'response'    => ['error' => 'curl错误or代码异常: ' . $e->getTraceAsString()],
            'push_id'     => TemuTools::makeUniqueJobId(),
        ];
        TemuNotify::pushError(json_encode($message, JSON_UNESCAPED_UNICODE), $e, $this->getSendLevel($pushType, $request));
        $this->saveErrorLog($message);

        if ($pushType === config('temu.common_uri.token-info-push')) {
            return ['success' => false, 'message' => $e->getTraceAsString()];
        }

        // 针对扫描表单申请和查询接口的特殊处理
        if (in_array($pushType, $this->getScanFormArr())) {
            // 扫描表单申请和查询接口不需要返回结果
            return ['success' => false, 'message' => $e->getMessage(), 'data' => $message['response']];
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
            'host'      => $host,
            'temu_host' => $temuHost,
        ];
    }

    /**
     * @desc 获取推送级别
     *
     * @param  string  $pushType
     * @param  array   $request
     *
     * @return string
     */
    private function getSendLevel(string $pushType, array $request): string
    {
        if (
            $pushType === config('temu.common_uri.token-info-push')
            || $pushType === config('temu.common_uri.warehouse-inventory-change-push')
            || in_array($pushType, $this->getScanFormArr())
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


    /**
     * @desc 获取只判断第一层success的接口
     *
     * @return array
     */
    private function getEmptyResultArr(): array
    {
        return [
            config('temu.common_uri.token-info-push'),
            config('temu.common_uri.outbound-order-info-push'),
            config('temu.common_uri.scan-form-apply'),
            config('temu.common_uri.scan-form-query')
        ];
    }


    /**
     * @desc 获取扫描表单相关接口
     *
     * @return array
     */
    private function getScanFormArr(): array
    {
        return [
            config('temu.common_uri.scan-form-apply'),
            config('temu.common_uri.scan-form-query')
        ];
    }
}
