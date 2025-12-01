<?php

namespace App\Jobs\SfExpress\Http;

use App\Exceptions\LogicException;
use App\Helper;
use App\Services\Business\Notify\SfNotify;
use App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\Tools\SfTools;
use App\Services\Business\ThirdpartyLogicServices\Service\Temu\Tools\TemuTools;
use App\Services\Internal\Notify\Feishu;
use Exception;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

trait SfHttp
{
    /**
     * @desc 发起推送请求
     *
     * @param  array   $request
     * @param  array   $logAppend
     * @param  string  $pushType
     * @param  string  $uri
     *
     * @return array|null
     */
    public function sendRequest(array $request, array $logAppend, string $pushType, string $uri): ?array
    {
        $hostArr = $this->getHost($uri);
        $host = $hostArr['host'];
        $sgHost = $hostArr['sg_host'];

        try {
            $uuid = Helper::getCurrentRequestUUidAndUserAndRoleName()['uuid'] ?? '';
            if (is_object($uuid)) {
                $uuid = $uuid->toString();
            }
            $response = Http::timeout(20)
                ->retry(3, 1000)
                ->asForm()
                ->withHeaders([
                    'z-request-id' => $uuid,
                ])
                ->post($host, $request);

            // 这里只做单条推送所以返回也是单条
            $res = SfTools::xmlToArray($response->body());
            $head = $res['Response']['Head'] ?? '';

            // TODO: 这里待定
            if ($head === 'OK' || $head === 'PART') {
                $this->logSuccess($response, $request, $logAppend, $pushType, $host, $sgHost);
                return ['success' => true, 'message' => 'success'];
            } else {
                return $this->handleLogicError($response, $request, $logAppend, $pushType, $host, $sgHost);
            }
        } catch (ConnectionException $e) {
            return $this->handleConnectionError($e, $request, $logAppend, $pushType, $host, $sgHost);
        } catch (RequestException $e) {
            return $this->handleRequestError($e, $request, $logAppend, $pushType, $host, $sgHost);
        } catch (Exception $e) {
            return $this->handleGeneralError($e, $request, $logAppend, $pushType, $host, $sgHost);
        }
    }

    /**
     * @desc 发起推送请求-json
     *
     * @param  array   $request
     * @param  array   $logAppend
     * @param  string  $pushType
     * @param  string  $uri
     *
     * @return array|null
     */
    public function sendRequestJson(array $request, array $logAppend, string $pushType, string $uri): ?array
    {
        $hostArr = $this->getHost($uri);
        $host = $hostArr['host'];
        $sgHost = $hostArr['sg_host'];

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

            // 成功：A1000
            // 失败：A1001
            if ($res['apiResultCode'] == 'A1000' && $res['apiResultData']['code'] == 1) {
                $this->logSuccess($response, $request, $logAppend, $pushType, $host, $sgHost, 'json');
                return ['success' => true, 'message' => 'success'];
            } else {
                return $this->handleLogicError($response, $request, $logAppend, $pushType, $host, $sgHost, 'json');
            }
        } catch (ConnectionException $e) {
            return $this->handleConnectionError($e, $request, $logAppend, $pushType, $host, $sgHost);
        } catch (RequestException $e) {
            return $this->handleRequestError($e, $request, $logAppend, $pushType, $host, $sgHost);
        } catch (Exception $e) {
            return $this->handleGeneralError($e, $request, $logAppend, $pushType, $host, $sgHost);
        }
    }

    /**
     * @desc 记录成功日志
     *
     * @param  Response  $response
     * @param  array     $request
     * @param  array     $logAppend
     * @param  string    $pushType
     * @param  string    $host
     * @param  string    $sgHost
     * @param  string    $protocol
     *
     * @throws LogicException
     */
    private function logSuccess(Response $response, array $request, array $logAppend, string $pushType, string $host, string $sgHost, string $protocol = 'xml'): void
    {
        $bodyArray = $protocol === 'xml' ? SfTools::xmlToArray($response->body()) : $response->json();
        $logResponse = [
            'status'     => $response->status(),
            'body'       => $response->body(),
            'body_array' => $bodyArray,
        ];

        $this->saveSuccessLog($request, $logResponse, $logAppend, $pushType, $host, $sgHost);
    }

    /**
     * @desc 处理逻辑错误
     *
     * @param  Response  $response
     * @param  array     $request
     * @param  array     $logAppend
     * @param  string    $pushType
     * @param  string    $host
     * @param  string    $sgHost
     * @param  string    $protocol
     *
     * @return null
     * @throws LogicException
     */
    private function handleLogicError(Response $response, array $request, array $logAppend, string $pushType, string $host, string $sgHost, string $protocol = 'xml')
    {
        $bodyArray = $protocol === 'xml' ? SfTools::xmlToArray($response->body()) : $response->json();
        $message = [
            'push_type'   => $pushType,
            'host'        => $host,
            'origin_host' => $sgHost,
            'append'      => $logAppend,
            'request'     => $request,
            'response'    => [
                'status'     => $response->status(),
                'body'       => $response->body(),
                'body_array' => $bodyArray,
            ],
            'push_id'     => TemuTools::makeUniqueJobId(),
        ];

        SfNotify::pushError(json_encode($message, JSON_UNESCAPED_UNICODE), new LogicException('logic error'), $this->getSendLevel($pushType, $request));

        $this->saveLogicError($message);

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
     * @param  string               $sgHost
     *
     * @return null
     */
    private function handleConnectionError(ConnectionException $e, array $request, array $logAppend, string $pushType, string $host, string $sgHost)
    {
        $message = [
            'push_type'   => $pushType,
            'host'        => $host,
            'origin_host' => $sgHost,
            'append'      => $logAppend,
            'request'     => $request,
            // @codingStandardsIgnoreLine
            'response'    => ['error' => 'http链接错误: ' . $e->getMessage()],
            'push_id'     => TemuTools::makeUniqueJobId(),
        ];

        SfNotify::pushError(json_encode($message, JSON_UNESCAPED_UNICODE), $e, $this->getSendLevel($pushType, $request));

        $this->saveErrorLog($message);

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
     * @param  string            $sgHost
     *
     * @return null
     */
    private function handleRequestError(RequestException $e, array $request, array $logAppend, string $pushType, string $host, string $sgHost)
    {
        $logResponse = [
            'status' => $e->response->status(),
            'body'   => $e->response->body(),
        ];

        $message = [
            'push_type'   => $pushType,
            'host'        => $host,
            'origin_host' => $sgHost,
            'append'      => $logAppend,
            'request'     => $request,
            'response'    => $logResponse,
            'push_id'     => TemuTools::makeUniqueJobId(),
        ];

        SfNotify::pushError(json_encode($message, JSON_UNESCAPED_UNICODE), $e, $this->getSendLevel($pushType, $request));

        $this->saveFailLog($message);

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
     * @param  string     $sgHost
     *
     * @return null
     */
    private function handleGeneralError(Exception $e, array $request, array $logAppend, string $pushType, string $host, string $sgHost)
    {
        $message = [
            'push_type'   => $pushType,
            'host'        => $host,
            'origin_host' => $sgHost,
            'append'      => $logAppend,
            'request'     => $request,
            // @codingStandardsIgnoreLine
            'response'    => ['error' => 'curl错误or代码异常: ' . $e->getTraceAsString()],
            'push_id'     => TemuTools::makeUniqueJobId(),
        ];

        SfNotify::pushError(json_encode($message, JSON_UNESCAPED_UNICODE), $e, $this->getSendLevel($pushType, $request));

        $this->saveErrorLog($message);

        return null;
    }

    /**
     * @desc 获取host
     *
     * @param  string  $uri
     *
     * @return array
     */
    private function getHost(string $uri): array
    {
        // 根据环境选择不同的url
        $env = config('sf_express.env');
        $testEnv = config('sf_express.test.environment_value_enum');
        $prodEnv = config('sf_express.prod.environment_value_enum');

        if (in_array($env, $testEnv)) {
            $sgUrl = config('sf_express.test.sg.url');
            $dispatch = config('sf_express.test.sg.dispatch');
        } elseif (in_array($env, $prodEnv)) {
            $sgUrl = config('sf_express.prod.sg.url');
            $dispatch = config('sf_express.prod.sg.dispatch');
        } else {
            // testing 环境不推送
            $sgUrl = '';
            $dispatch = '';
        }

        $sgHost = $sgUrl . '/' . $uri;
        $host = $dispatch . encrypt(urlencode($sgHost));

        return [
            'host'    => $host,
            'sg_host' => $sgHost,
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
        return Feishu::LEVEL_ERROR;
    }
}
