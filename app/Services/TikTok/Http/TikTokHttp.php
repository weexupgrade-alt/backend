<?php

namespace App\Services\TikTok\Http;

use App\Helper;
use App\Models\Tiktok\ThirdPartyShopInfo;
use App\Models\Tiktok\TkRequestErrorLog;
use App\Models\Tiktok\TkRequestSuccessLog;
use App\Services\Notify\TikTokNotify;
use App\Services\TikTok\Tools\TikTokTools;
use Illuminate\Support\Facades\Http;

trait TikTokHttp
{
    /**
     * @desc 发送请求
     *
     * @param  string              $requestType
     * @param  ThirdPartyShopInfo  $shopInfo
     * @param  array               $queryData
     * @param  array               $postData
     * @param  array               $append
     * @param  string              $logLevel
     *
     * @return array
     */
    public static function sendRequest(string $requestType, ThirdPartyShopInfo $shopInfo, array $queryData, array $postData, array $append, string $logLevel): array
    {
        [$host, $tkHost, $contentType, $method] = self::getRequestConfig($shopInfo, $queryData, $postData, $requestType);

        $logShopInfo = [
            'user_id'   => $shopInfo->user_id,
            'shop_id'   => $shopInfo->shop_id,
            'shop_name' => $shopInfo->shop_name,
        ];

        try {
            $client = Http::timeout(4)
                ->retry(3, 1000)
                ->withHeaders(['x-tts-access-token' => $shopInfo->shop_access_token])
                ->contentType($contentType);

            if ($contentType === 'application/json') {
                $response = $client->$method($host, $postData);
            } else {
                $response = $client->$method($host);
            }

            $res = $response->json();

            $message = [
                'request_type' => $requestType,
                'shop_info'    => $logShopInfo,
                'request'      => [
                    'query_data' => $queryData,
                    'post_data'  => $postData
                ],
                'response'     => $res,
                'method'       => $method,
                'append'       => $append,
                'request_id'   => TikTokTools::makeUniqueRequestId(),
                'host'         => $host,
                'origin_host'  => $tkHost
            ];
            if ($res['code'] !== 0) {
                TikTokNotify::tkRequestFailNotify($requestType, $shopInfo, json_encode($message, JSON_UNESCAPED_UNICODE), $logLevel);
                self::saveFailLog($message);

                return ['success' => false, 'msg' => $res['message'], 'data' => $res['data'] ?? []];
            } else {
                self::saveSuccessLog($message);

                return ['success' => true, 'msg' => $res['message'], 'data' => $res['data']];
            }
        } catch (\Illuminate\Http\Client\ConnectionException $e) {
            $message = [
                'request_type' => $requestType,
                'shop_info'    => $logShopInfo,
                'request'      => [
                    'query_data' => $queryData,
                    'post_data'  => $postData
                ],
                'response'     => ['error' => 'http链接错误: ' . $e->getMessage()],
                'method'       => $method,
                'append'       => $append,
                'request_id'   => TikTokTools::makeUniqueRequestId(),
                'host'         => $host,
                'origin_host'  => $tkHost,
            ];
            TikTokNotify::tkRequestFailNotify($requestType, $shopInfo, json_encode($message, JSON_UNESCAPED_UNICODE), $logLevel);
            self::saveFailLog($message);

            return ['success' => false, 'msg' => $e->getMessage(), 'data' => []];
        } catch (\Illuminate\Http\Client\RequestException $e) {
            $message = [
                'request_type' => $requestType,
                'shop_info'    => $logShopInfo,
                'request'      => [
                    'query_data' => $queryData,
                    'post_data'  => $postData
                ],
                'response'     => [
                    'status' => $e->response->status(),
                    'body'   => $e->response->json()
                ],
                'method'       => $method,
                'append'       => $append,
                'request_id'   => TikTokTools::makeUniqueRequestId(),
                'host'         => $host,
                'origin_host'  => $tkHost,
            ];
            TikTokNotify::tkRequestFailNotify($requestType, $shopInfo, json_encode($message, JSON_UNESCAPED_UNICODE), $logLevel);
            self::saveFailLog($message);

            return ['success' => false, 'msg' => $e->getMessage(), 'data' => []];
        } catch (\Exception $e) {
            $message = [
                'request_type' => $requestType,
                'shop_info'    => $logShopInfo,
                'request'      => [
                    'query_data' => $queryData,
                    'post_data'  => $postData
                ],
                'response'     => ['error' => 'curl错误or代码异常: ' . $e->getMessage()],
                'method'       => $method,
                'append'       => $append,
                'request_id'   => TikTokTools::makeUniqueRequestId(),
                'host'         => $host,
                'origin_host'  => $tkHost,
            ];
            TikTokNotify::tkRequestFailNotify($requestType, $shopInfo, json_encode($message, JSON_UNESCAPED_UNICODE), $logLevel);
            self::saveFailLog($message);

            return ['success' => false, 'msg' => $e->getMessage(), 'data' => []];
        }
    }


    /**
     * @desc 店铺授权请求
     *
     * @param  string  $requestType
     * @param  array   $queryData
     * @param  array   $postData
     * @param  array   $append
     * @param  string  $logLevel
     * @param  string  $accessToken
     *
     * @return array
     */
    public static function authShopRequest(string $requestType, array $queryData, array $postData, array $append, string $logLevel, string $accessToken = ''): array
    {
        $logShopInfo = [
            'user_id'   => $append['user_id'],
            'shop_id'   => '',
            'shop_name' => '',
        ];
        $host = config("tiktok.common_url.{$requestType}.host");
        $uri = config("tiktok.common_url.{$requestType}.uri");
        $contentType = config("tiktok.common_url.{$requestType}.content_type");
        $method = config("tiktok.common_url.{$requestType}.method");
        $queryData['app_key'] = config('tiktok.env') !== 'production' ? config('tiktok.test.app_key') : config('tiktok.prod.app_key');

        if ($requestType === 'get-token') {
            $queryData['app_secret'] = config('tiktok.env') !== 'production' ? config('tiktok.test.app_secret') : config('tiktok.prod.app_secret');
            $queryData['grant_type'] = 'authorized_code';
        } else {
            $queryData['timestamp'] = time();
            $queryData['sign'] = TikTokTools::makeSign($uri, $contentType, $queryData, $postData);
        }

        $url = $host . $uri . '?' . http_build_query($queryData);
        [$host, $tkHost] = TikTokHttp::getHost($url);

        try {
            $client = Http::timeout(4)
                ->retry(3, 1000)
                ->contentType($contentType);

            if ($requestType === 'get-shop') {
                $client->withHeaders(['x-tts-access-token' => $accessToken]);
            }

            $response = $client->$method($host);

            $res = $response->json();

            $message = [
                'request_type' => $requestType,
                'shop_info'    => $logShopInfo,
                'request'      => [
                    'query_data' => $queryData,
                    'post_data'  => $postData
                ],
                'response'     => $res,
                'method'       => $method,
                'append'       => $append,
                'request_id'   => TikTokTools::makeUniqueRequestId(),
                'host'         => $host,
                'origin_host'  => $tkHost
            ];
            if ($res['code'] !== 0) {
                TikTokNotify::tkShopAuthFailNotify($requestType, json_encode($message, JSON_UNESCAPED_UNICODE), $logLevel);
                self::saveFailLog($message);

                return ['success' => false, 'msg' => $res['message'], 'data' => $res['data'] ?? []];
            } else {
                self::saveSuccessLog($message);

                return ['success' => true, 'msg' => $res['message'], 'data' => $res['data']];
            }
        } catch (\Illuminate\Http\Client\ConnectionException $e) {
            $message = [
                'request_type' => $requestType,
                'shop_info'    => $logShopInfo,
                'request'      => [
                    'query_data' => $queryData,
                    'post_data'  => $postData
                ],
                'response'     => ['error' => 'http链接错误: ' . $e->getMessage()],
                'method'       => $method,
                'append'       => $append,
                'request_id'   => TikTokTools::makeUniqueRequestId(),
                'host'         => $host,
                'origin_host'  => $tkHost,
            ];
            TikTokNotify::tkShopAuthFailNotify($requestType, json_encode($message, JSON_UNESCAPED_UNICODE), $logLevel);
            self::saveFailLog($message);

            return ['success' => false, 'msg' => $e->getMessage(), 'data' => []];
        } catch (\Illuminate\Http\Client\RequestException $e) {
            $message = [
                'request_type' => $requestType,
                'shop_info'    => $logShopInfo,
                'request'      => [
                    'query_data' => $queryData,
                    'post_data'  => $postData
                ],
                'response'     => [
                    'status' => $e->response->status(),
                    'body'   => $e->response->json()
                ],
                'method'       => $method,
                'append'       => $append,
                'request_id'   => TikTokTools::makeUniqueRequestId(),
                'host'         => $host,
                'origin_host'  => $tkHost,
            ];
            TikTokNotify::tkShopAuthFailNotify($requestType, json_encode($message, JSON_UNESCAPED_UNICODE), $logLevel);
            self::saveFailLog($message);

            return ['success' => false, 'msg' => $e->getMessage(), 'data' => []];
        } catch (\Exception $e) {
            $message = [
                'request_type' => $requestType,
                'shop_info'    => $logShopInfo,
                'request'      => [
                    'query_data' => $queryData,
                    'post_data'  => $postData
                ],
                'response'     => ['error' => 'curl错误or代码异常: ' . $e->getMessage()],
                'method'       => $method,
                'append'       => $append,
                'request_id'   => TikTokTools::makeUniqueRequestId(),
                'host'         => $host,
                'origin_host'  => $tkHost,
            ];
            TikTokNotify::tkShopAuthFailNotify($requestType, json_encode($message, JSON_UNESCAPED_UNICODE), $logLevel);
            self::saveFailLog($message);

            return ['success' => false, 'msg' => $e->getMessage(), 'data' => []];
        }
    }


    /**
     * @desc   订单出库后推送订单出库信息请求
     *
     * @param  string              $requestType
     * @param  ThirdPartyShopInfo  $shopInfo
     * @param  array               $formData
     * @param  array               $append
     * @param  string              $logLevel
     *
     * @return array
     */
    public static function packageFulfillmentInformationFeedback(string $requestType, ThirdPartyShopInfo $shopInfo, array $formData, array $append, string $logLevel): array
    {
        $host = config("tiktok.common_url.{$requestType}.host");
        $uri = config("tiktok.common_url.{$requestType}.uri");
        $method = config("tiktok.common_url.{$requestType}.method");

        $url = $host . $uri;
        [$host, $tkHost] = self::getHost($url);

        $formData['provider_id'] = config('tiktok.env') !== 'production' ? config('tiktok.test.b_provider_id') : config('tiktok.prod.b_provider_id');
        $paramJson = json_encode($formData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        $queryData = [
            'app_key'    => config('tiktok.env') !== 'production' ? config('tiktok.test.b_app_key') : config('tiktok.prod.b_app_key'),
            'param_json' => $paramJson,
            'timestamp'  => time(),
            'version'    => '1.0'
        ];
        $queryData['sign'] = TikTokTools::makeFeedbackSign($queryData);

        $logShopInfo = [
            'user_id'   => $shopInfo->user_id,
            'shop_id'   => $shopInfo->shop_id,
            'shop_name' => $shopInfo->shop_name,
        ];

        try {
            $response = Http::timeout(4)
                ->retry(3, 1000)
                ->asForm()
                ->$method(
                    $tkHost,
                    $queryData
                ); # 这里先不走中转
            $res = $response->json();

            $message = [
                'request_type' => $requestType,
                'shop_info'    => $logShopInfo,
                'request'      => $queryData,
                'response'     => $res,
                'method'       => $method,
                'append'       => $append,
                'request_id'   => TikTokTools::makeUniqueRequestId(),
                'host'         => $host,
                'origin_host'  => $tkHost
            ];

            if ($res['code'] !== 0) {
                // TODO 是否需要判断内层错误码 待定
                TikTokNotify::tkRequestFailNotify($requestType, $shopInfo, json_encode($message, JSON_UNESCAPED_UNICODE), $logLevel);
                self::saveFailLog($message);

                return ['success' => false, 'msg' => $res['msg'], 'data' => $res['data'] ?? []];
            } else {
                self::saveSuccessLog($message);

                return ['success' => true, 'msg' => $res['msg'], 'data' => $res['data']];
            }
        } catch (\Illuminate\Http\Client\ConnectionException $e) {
            $message = [
                'request_type' => $requestType,
                'shop_info'    => $logShopInfo,
                'request'      => $queryData,
                'response'     => ['error' => 'http链接错误: ' . $e->getMessage()],
                'method'       => $method,
                'append'       => $append,
                'request_id'   => TikTokTools::makeUniqueRequestId(),
                'host'         => $host,
                'origin_host'  => $tkHost,
            ];
            TikTokNotify::tkRequestFailNotify($requestType, $shopInfo, json_encode($message, JSON_UNESCAPED_UNICODE), $logLevel);
            self::saveFailLog($message);

            return ['success' => false, 'msg' => $e->getMessage(), 'data' => []];
        } catch (\Illuminate\Http\Client\RequestException $e) {
            $message = [
                'request_type' => $requestType,
                'shop_info'    => $logShopInfo,
                'request'      => $queryData,
                'response'     => [
                    'status' => $e->response->status(),
                    'body'   => $e->response->json()
                ],
                'method'       => $method,
                'append'       => $append,
                'request_id'   => TikTokTools::makeUniqueRequestId(),
                'host'         => $host,
                'origin_host'  => $tkHost,
            ];
            TikTokNotify::tkRequestFailNotify($requestType, $shopInfo, json_encode($message, JSON_UNESCAPED_UNICODE), $logLevel);
            self::saveFailLog($message);

            return ['success' => false, 'msg' => $e->getMessage(), 'data' => []];
        } catch (\Exception $e) {
            $message = [
                'request_type' => $requestType,
                'shop_info'    => $logShopInfo,
                'request'      => $queryData,
                'response'     => ['error' => 'curl错误or代码异常: ' . $e->getMessage()],
                'method'       => $method,
                'append'       => $append,
                'request_id'   => TikTokTools::makeUniqueRequestId(),
                'host'         => $host,
                'origin_host'  => $tkHost,
            ];
            TikTokNotify::tkRequestFailNotify($requestType, $shopInfo, json_encode($message, JSON_UNESCAPED_UNICODE), $logLevel);
            self::saveFailLog($message);

            return ['success' => false, 'msg' => $e->getMessage(), 'data' => []];
        }
    }


    /**
     * @desc 获取请求配置
     *
     * @param  ThirdPartyShopInfo  $shopInfo
     * @param  array               $queryData
     * @param  array               $postData
     * @param  string              $requestType
     *
     * @return array
     */
    private static function getRequestConfig(ThirdPartyShopInfo $shopInfo, array $queryData, array $postData, string $requestType): array
    {
        $host = config("tiktok.common_url.{$requestType}.host");
        $originUri = config("tiktok.common_url.{$requestType}.uri");
        $contentType = config("tiktok.common_url.{$requestType}.content_type");
        $method = config("tiktok.common_url.{$requestType}.method");

        $uri = match ($requestType) {
            'mark-package-as-shipped' => str_replace('{order_id}', $queryData['order_id'], $originUri),
            'get-package-shipping-document' => str_replace('{package_id}', $queryData['package_id'], $originUri),
            default => $originUri,
        };

        unset($queryData['order_id'], $queryData['package_id']);

        if ($requestType === 'refresh-token') {
            $queryData = [
                'app_key'       => config('tiktok.env') !== 'production' ? config('tiktok.test.app_key') : config('tiktok.prod.app_key'),
                'app_secret'    => config('tiktok.env') !== 'production' ? config('tiktok.test.app_secret') : config('tiktok.prod.app_secret'),
                'refresh_token' => $shopInfo->shop_refresh_token,
                'grant_type'    => 'refresh_token'
            ];
        } else {
            $queryData['app_key'] = config('tiktok.env') !== 'production' ? config('tiktok.test.app_key') : config('tiktok.prod.app_key');
            $queryData['timestamp'] = time();
            $queryData['shop_cipher'] = $shopInfo->tk_shop_cipher;
        }

        $queryData['sign'] = TikTokTools::makeSign($uri, $contentType, $queryData, $postData);

        $url = $host . $uri . '?' . http_build_query($queryData);
        [$host, $tkOriginHost] = self::getHost($url);

        return [$host, $tkOriginHost, $contentType, $method];
    }


    /**
     * @desc 获取host
     *
     * @param  string  $url
     *
     * @return array
     */
    private static function getHost(string $url): array
    {
        // 根据环境选择不同的url
        $env = config('tiktok.env');
        $testEnv = config('tiktok.test.environment_value_enum');
        $prodEnv = config('tiktok.prod.environment_value_enum');

        if (in_array($env, $testEnv)) {
            $dispatch = config('tiktok.test.dispatch');
        } elseif (in_array($env, $prodEnv)) {
            $dispatch = config('tiktok.prod.dispatch');
        } else {
            // testing 环境不推送
            $dispatch = '';
        }

        $host = $dispatch . encrypt(urlencode($url));

        return [$host, $url];
    }


    /**
     * @desc 保存请求成功日志
     *
     * @param  array  $message
     */
    private static function saveSuccessLog(array $message): void
    {
        Helper::writeLog('tiktok-request-success-log', [
            'request_type'      => $message['request_type'],
            'request'           => $message['request'],
            'response'          => $message['response'],
            'append'            => $message['append'],
            'tiktok_request_id' => $message['request_id'],
            'host'              => $message['host'],
            'origin_host'       => $message['origin_host'],
        ]);
        TKRequestSuccessLog::create([
            'user_id'      => $message['shop_info']['user_id'],
            'request_type' => $message['request_type'],
            'shop_info'    => $message['shop_info'],
            'request'      => $message['request'],
            'response'     => $message['response'],
            'method'       => $message['method'],
            'append'       => $message['append'],
            'request_id'   => $message['request_id'],
            'host'         => $message['host'],
            'origin_host'  => $message['origin_host'],
        ]);
    }


    /**
     * @desc 保存请求失败日志
     *
     * @param  array  $message
     */
    private static function saveFailLog(array $message): void
    {
        Helper::writeLog('tiktok-request-fail-log', [
            'request_type'      => $message['request_type'],
            'request'           => $message['request'],
            'response'          => $message['response'],
            'append'            => $message['append'],
            'tiktok_request_id' => $message['request_id'],
            'host'              => $message['host'],
            'origin_host'       => $message['origin_host'],
        ]);
        TkRequestErrorLog::create([
            'user_id'      => $message['shop_info']['user_id'],
            'request_type' => $message['request_type'],
            'shop_info'    => $message['shop_info'],
            'request'      => $message['request'],
            'response'     => $message['response'],
            'method'       => $message['method'],
            'append'       => $message['append'],
            'request_id'   => $message['request_id'],
            'host'         => $message['host'],
            'origin_host'  => $message['origin_host'],
        ]);
    }
}
