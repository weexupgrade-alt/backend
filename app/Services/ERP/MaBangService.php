<?php

namespace App\Services\ERP;

use App\Helper;
use App\User;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ClientException;

class MaBangService
{
    const URL = 'http://www.api.mabangerp.com/mabang3/api';
    const APP_KEY = 'MTAwMjIyLDAsMTAwMTUw';
    const TOKEN = '98aa60827c7d62eb446f9346541af1c9';
    const ACTIONS = [
        'get_oauth_info' => 'get-OAuth-Info',
        'get_product_info' => 'get-Product-Info',
        'send_hwc_product' => 'send-hwc-product',
        'translation_order_info' => 'translation-Order-Info',
        'get_order_info' => 'get-Order-Info',
        'changed_error_order' => 'changed-error-order'
    ];

    protected $client;
    protected $user;

    public function __construct()
    {
        $this->client = new Client();
    }

    public static function getHeader()
    {
        return [
            'Content-Type' => 'application/json; charset=utf-8',
        ];
    }

    public static function getCommonData($action, $accessToken = null)
    {
        $data = [
            'sysData' => [
                'token' => static::TOKEN,
                'appKey' => static::APP_KEY,
                'action' => static::ACTIONS[$action],
                'version' => 'v1'
            ],
        ];

        if ($accessToken) {
            $data['sysData']['accessToken'] = $accessToken;
        }

        return $data;
    }

    public function Authorize($user, $accountId)
    {
        $user->erp_name = User::ERP_MABANG;
        $user->erp_account_id = $accountId;
        $user->save();

        $params = json_encode(array_merge(
            [
                'data' => [
                    'tCompanyId' => $accountId, // 100481
                    'redirectUrl' => route('mabang-authorize-call-back')
                ]
            ],
            $this->getCommonData('get_oauth_info')
        ));

        try {
            $response = $this->client->request('POST', static::URL, [
                'body' => $params,
                'headers' => $this->getHeader()
            ]);
        } catch (ClientException $exception) {
            $message = $exception->getMessage();
            $requestBody = json_encode($exception->getRequest());
            $responseBody = $exception->getResponse()->getBody();
            Helper::custom_logs('mabang_authorize', "Request error: {$message}, Request: {$requestBody}, Response: {$responseBody}");
            return null;
        }

        $json = json_encode($params);
        Helper::custom_logs('mabang_authorize', "Request: {$json}, Response: code {$response->getStatusCode()}, {$response->getBody()}");
        return (string) $response->getBody();
    }

    public function getProductInfo($user, $page)
    {
        $params = array_merge(
            [
                'data' => [
                    'page' => $page, //100481
                    'startTime' => '2015-08-06',
                    'endTime' => date('Y-m-d', time())
                ]
            ],
            $this->getCommonData('get_product_info', $user->erp_access_token)
        );

        $params = json_encode($params);
        $params = '?reqData=' . $params;

        Helper::custom_logs('mabang_get_product_info', $params);
        $res = Helper::curl(static::URL . $params);
        Helper::custom_logs('mabang_get_product_info', $res);

        return $res;
    }

    public function sendHwcProduct($user, $items)
    {
        $products = [];

        foreach ($items as $item) {
            $products[] = [
                'skuId' => $item->barCode,
                'sku' => $item->SKU,
                'name' => $item->declareChineseName,
                'inventory' => $item->totalCount(),
                'specification' => '',
            ];
        }

        $params = json_encode(array_merge(
            ['data' => $products],
            $this->getCommonData('send_hwc_product', $user->erp_access_token)
        ));

        try {
            $response = $this->client->request('POST', static::URL, [
                'body' => $params,
                'headers' => $this->getHeader()
            ]);
        } catch (ClientException $exception) {
            $message = $exception->getMessage();
            $requestBody = json_encode($exception->getRequest());
            $responseBody = $exception->getResponse()->getBody();
            Helper::custom_logs('mabang_send_product_info', "Request error: {$message}, Request: {$requestBody}, Response: {$responseBody}");
            return null;
        }

        Helper::custom_logs('mabang_send_product_info', "Request: {$params}, Response: code {$response->getStatusCode()}, {$response->getBody()}");
        return (string) $response->getBody();
    }

    public function translationOrderInfo($user, $items)
    {
        $params = array_merge(
            ['data' => $items],
            $this->getCommonData('translation_order_info', $user->erp_access_token)
        );
        $params = json_encode($params);
        Helper::custom_logs('mabang_translation_order_info', "Request: {$params}");

        try {
            $response = $this->client->request('POST', static::URL, [
                'body' => $params,
                'headers' => $this->getHeader()
            ]);
        } catch (ClientException $exception) {
            $message = $exception->getMessage();
            $requestBody = json_encode($exception->getRequest());
            $responseBody = $exception->getResponse()->getBody();
            Helper::custom_logs('mabang_translation_order_info', "Request error: {$message}, Request: {$requestBody}, Response: {$responseBody}");
            return null;
        }

        Helper::custom_logs('mabang_translation_order_info', "Request: {$params}, Response: code {$response->getStatusCode()}, {$response->getBody()}");
        return (string) $response->getBody();
    }

    public function changedErrorOrder($user, $items)
    {
        $params = array_merge(
            ['data' => $items],
            $this->getCommonData('changed_error_order', $user->erp_access_token)
        );
        $params = json_encode($params);

        try {
            $response = $this->client->request('POST', static::URL, [
                'body' => $params,
                'headers' => $this->getHeader()
            ]);
        } catch (ClientException $exception) {
            $message = $exception->getMessage();
            $requestBody = json_encode($exception->getRequest());
            $responseBody = $exception->getResponse()->getBody();
            Helper::custom_logs('mabang_changed_error_order', "Request error: {$message}, Request: {$requestBody}, Response: {$responseBody}");
            return null;
        }

        Helper::custom_logs('mabang_changed_error_order', "Request: {$params}, Response: code {$response->getStatusCode()}, {$response->getBody()}");
        return (string) $response->getBody();
    }

    public function getOrderInfo($user, $page)
    {
        $params = array_merge(
            [
                'data' => [
                    'page' => $page, //100481
                    'startTime' => date('Y-m-d', time() - 86400 * 4) . ' 00:00:00',
                    'endTime' => date('Y-m-d', time() + 86400) . ' 00:00:00'
                ]
            ],
            $this->getCommonData('get_order_info', $user->erp_access_token)
        );
        $params = json_encode($params);

        try {
            $response = $this->client->request('POST', static::URL, [
                'body' => $params,
                'headers' => $this->getHeader()
            ]);
        } catch (ClientException $exception) {
            $message = $exception->getMessage();
            $requestBody = json_encode($exception->getRequest());
            $responseBody = $exception->getResponse()->getBody();
            Helper::custom_logs('mabang_get_order_info', "Request error: {$message}, Request: {$requestBody}, Response: {$responseBody}");
            return null;
        }

        Helper::custom_logs('mabang_get_order_info', "Request: {$params}, Response: code {$response->getStatusCode()}, {$response->getBody()}");
        return json_decode((string) $response->getBody());
    }
}
