<?php

namespace App\Services\Sales;

use App\Exceptions\LogicException;
use App\Helper;
use Carbon\Carbon;
use GuzzleHttp\Exception\RequestException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

class AliExpressService
{
    const ALI_LOGISTICS_STATUS_SHIPPING = "SHIPPING"; // 已揽件
    const ALI_LOGISTICS_STATUS_RECEIVECODE = "RECEIVECODE"; // 接收取件码
    const ALI_LOGISTICS_STATUS_SENTOUT = "SENTOUT"; // 已出库
    const ALI_LOGISTICS_STATUS_ONTHEWAY = "ONTHEWAY";   // 运输中
    const ALI_LOGISTICS_STATUS_DISPATCHING = "DISPATCHING"; // 派件中
    const ALI_LOGISTICS_STATUS_SIGNED = "SIGNED";   // 已签收

    protected static $cacheAccessTokenKey = 'aliexpress_access_token';

    // TEST
    const URL = 'https://140.143.140.201:8065/inforomNew/';
    const APP_KEY = '6f697a2f-b896-4851-a96a-6982c0b91344';

    // PRODUCTION
    const PRODUCTION_URL = 'https://140.143.178.21:8065/inforomNew/';
    const PRODUCTION_APP_KEY = '2f2695a2-3480-4032-a9a0-3324825caab5';

    const STORE_CODE = '';
    const LOCATION_ID = '';

    const BUSINESS_CODE = '01006';
    const USERNAME = 'aliexpress2020';
    const PASSWORD = 'Ali2@2@123';

    const PRODUCTION_USERNAME = 'smt_us_lt1';
    const PRODUCTION_PASSWORD = 'Smt@lt1$';

    const ACTIONS = [
        'login'                  => 'v1/rest/authLogin.vc', // 1.1
//        'get-orders'             => 'v1/rest/returnOrders.vc', // 2.2
        'get-orders'             => 'v1/smt/returnOrders.vc', // 2.11
        'get-logistics'          => 'v1/rest/logisticsInformation.vc', // 2.3
        'order-success-callback' => 'v1/smt/returnOrdersCall.vc', // 2.12
    ];

    public function setTokenCache($value, $expired)
    {
        Cache::put(static::$cacheAccessTokenKey, $value, Carbon::parse($expired)->diffInSeconds());
    }

    public function getTokenCache()
    {
        if (Cache::has(static::$cacheAccessTokenKey)) {
            return Cache::get(static::$cacheAccessTokenKey);
        }

        return null;
    }

    public function forgetTokenCache()
    {
        Cache::forget(static::$cacheAccessTokenKey);
    }

    public function getToken()
    {
        if ($token = $this->getTokenCache()) {
            return $token;
        }

        $login = $this->login();

        return $login['token'];
    }

    public function getHeader($url = '')
    {
        $header = [
            'Content-Type' => 'application/json',
            'KeyId'        => Helper::isStaging() ? static::APP_KEY : static::PRODUCTION_APP_KEY,
            'BusinessCode' => static::BUSINESS_CODE,
        ];

        if ($url != static::ACTIONS['login']) {
            $header['token'] = $this->getToken();
        }

        return $header;
    }

    /**
     * @param        $url
     * @param        $params
     * @param string $method
     * @param bool   $retry
     * @return mixed
     * @throws \App\Exceptions\LogicException
     */
    public function httpRequest($url, $params, $method = 'post', $retry = true)
    {
        $header = $this->getHeader($url);

        $fullUrl = static::URL . $url;
        if (Helper::isStaging() == false) {
            $fullUrl = static::PRODUCTION_URL . $url;
        }

//        dump($fullUrl);
//        dump($header);
//        dump($params);

        // todo log
        try {
            $response = Http::withHeaders($header)->withoutVerifying()->$method($fullUrl, $params);
        } catch (RequestException $e) {
            throw new LogicException('请求 ali 接口失败. ' . $e->getMessage());
        } catch (ConnectionException $e) {
            throw new LogicException('请求 ali 接口失败. ' . $e->getMessage());
        }

//        dump($response->json());
        // 先记录一下请求日志
        Helper::WriteLog('zipto_api_ali_request', "\n");
        Helper::WriteLog('zipto_api_ali_request', "url: " . $fullUrl);
        Helper::WriteLog('zipto_api_ali_request', "header: " . json_encode($header));
        Helper::WriteLog('zipto_api_ali_request', "params: " . json_encode($params));
        Helper::WriteLog('zipto_api_ali_request', "response status: " . $response->status());
        Helper::WriteLog('zipto_api_ali_request', "response body: " . $response->body());

        if (!$response->ok()) {
            throw new LogicException('请求 ali 接口异常; status:' . $response->status());
        }

        $responseBody = $response->json();

//        dump($responseBody);
        // 如果缓存过期,删除cache中的token缓存,并重试该接口
        if ($retry) {
            if (key_exists('status', $responseBody) && $responseBody['status'] == 'FAILED') {
                if (key_exists('msg', $responseBody) && strpos($responseBody['msg'], 'token timeout') !== false) {
                    $this->forgetTokenCache();
                    return $this->httpRequest($url, $params, $method = 'post', $retry = false);
                }
            }
        }

        return $responseBody;
    }

    public function login()
    {
        $params = [
            'username' => static::USERNAME,
            'password' => static::PASSWORD,
        ];
        if (Helper::isStaging() == false) {
            $params = [
                'username' => static::PRODUCTION_USERNAME,
                'password' => static::PRODUCTION_PASSWORD,
            ];
        }

        $response = $this->httpRequest(static::ACTIONS['login'], $params);

        if (!key_exists('status', $response) || $response['status'] != 'SUCCESS' || !isset($response['token'])) {
            $message = isset($response['msg']) ? "message: " . $response['msg'] : '';

            throw new LogicException("请求 ali login接口失败." . $message);
        }

        $this->setTokenCache($response['token'], $response['expired']);

        return $response;
    }

    public function getOrders($params)
    {
        return $this->httpRequest(static::ACTIONS['get-orders'], $params);
    }

    public function getLogistics($params)
    {
        return $this->httpRequest(static::ACTIONS['get-logistics'], $params);
    }

    public function orderSuccessCallback($params)
    {
        return $this->httpRequest(static::ACTIONS['order-success-callback'], $params);
    }
}
