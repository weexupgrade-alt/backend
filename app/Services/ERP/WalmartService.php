<?php

namespace App\Services\ERP;

use App\Helper;
use Carbon\Carbon;
use Hashids\Hashids;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ClientException;

class WalmartService
{
    const SVC_NAME = 'Drop Ship Vendor Services';
    const CONSUMER_ID = '237368d9-87f4-438b-b330-cb56f704fdaf';
    const CONSUMER_CHANNEL_TYPE = 'd62e611e-606e-41b9-96cf-38ee37331c47';
    const PRIVATE_KEY = 'MIICdgIBADANBgkqhkiG9w0BAQEFAASCAmAwggJcAgEAAoGBAK4M+G1GCJt7X534xzJ2L0tA7n4hdmzV/qRnvkWbsZgcXKd+7WKmj2JduAYyLO4/WH8GIVXegQf2b8g77bMYSXa9gNqH1mHoHBv2harhPe1L4JMkXQJUGO1TL4q61SS52AoNSqNT75xgyUnAJu6FxmcxaerDadvauStgBvqIgD1NAgMBAAECgYBSYxVdNF9yqc2zC0XPXx438v5xegmCrzEgRXNNo8tHA3XgWzanEcyhdVdcp3eZNyb+yboR2Ycea8qx75wuwHpVEHtEzActHrJt7UzlLVWWjFdzqa5TeqBIFRWt+body7tToapr4EyzUaMN/KaoTFXEuaDql85RhJaTWpXLRZkwQQJBAN4Cb3A3+LUP5euJwkGaINxKyCN+TF2z2YylSRy+163yiddFAc7eJkuWBGfAQshBtwpy7UZ4fh5jSsW7soltZtkCQQDIss8uS8v+8m0SI+DhkZQj0Df0yfBMOEMMpx0hk7jSUd/DbnARDczo5js7BJPIwdx4ttG2XuUhZCd2jXLYy8mVAkBccxEq3vP/mjY5hm1RWjiS48VCGob8gjd2vSGcCdDQy+4gqcjd915lHXyKI+Lrd4ocnM04ClcimmB5xPbNCbTJAkEAutjt1bYvZ12feeH5PUfhWS5Cyh0vIGbI1YDHuDjlOrmKz1GD9/yXJsUho6JxS9hgP+pEd7sFKv8pVk/9+iRPuQJAUjHW2U+2CuiL/4jivItUmlT5TudOi7+eHoAmEInY5cGSUb8KOoa5GTrewfYlCeJK88t4FCupO61pcbWIfBuF3A==';
    const ACTIONS = [
        'get_released_orders' => 'orders/released',
    ];

    protected $client;

    public function __construct()
    {
        $this->client = new Client();
    }

    public function getHeader($url, $method)
    {
        $timestamp = round(microtime(true) * 1000);

        return [
            'Content-Type' => 'application/json',
            'Accept' => 'application/json',
            'WM_SVC.NAME' => static::SVC_NAME,
            'WM_QOS.CORRELATION_ID' => Carbon::now()->format('YmdHis.u'),
            'WM_CONSUMER.ID' => static::CONSUMER_ID,
            'WM_SEC.TIMESTAMP' => $timestamp,
            'WM_SEC.AUTH_SIGNATURE' => $this->getAuthSignature($url, $method, $timestamp),
            'WM_CONSUMER.CHANNEL.TYPE' => static::CONSUMER_CHANNEL_TYPE,
        ];
    }

    function getAuthSignature($url, $requestMethod, $timestamp)
    {
        $authData = static::CONSUMER_ID . "\n";
        $authData .= $url . "\n";
        $authData .= $requestMethod . "\n";
        $authData .= $timestamp . "\n";

        $pem = $this->convertPkcs8ToPem(base64_decode(static::PRIVATE_KEY));
        $privateKey = openssl_pkey_get_private($pem);
        $hash = defined("OPENSSL_ALGO_SHA256") ? OPENSSL_ALGO_SHA256 : "sha256";

        if (openssl_sign($authData, $signature, $privateKey, $hash)) {
            return base64_encode($signature);
        }

        return null;
    }

    function convertPkcs8ToPem($der)
    {
        static $BEGIN_MARKER = "-----BEGIN PRIVATE KEY-----";
        static $END_MARKER = "-----END PRIVATE KEY-----";
        $key = base64_encode($der);
        $pem = $BEGIN_MARKER . "\n";
        $pem .= chunk_split($key, 64, "\n");
        $pem .= $END_MARKER . "\n";
        return $pem;
    }

    public function getReleasedOrders()
    {
        try {
            $url = 'https://api-gateway.walmart.com/v3/orders/released';
            $method = 'GET';
            $r = [
                'headers' => $this->getHeader($url, $method),
                'query' => [
                    'shipNode' => '4504107',
                    'limit' => 1000,
                    'createdStartDate' => date('Y-m-d', time() - 86400 * 4)
                ]
            ];
            $response = $this->client->request($method, $url, $r);
        } catch (ClientException $exception) {
            $message = $exception->getMessage();
            $requestBody = json_encode($r);
            $responseBody = $exception->getResponse()->getBody();
            \Log::error("[Walmart]Get order error: {$message}, Request: {$requestBody}, Response: {$responseBody}");
            return null;
        }

        return (string) $response->getBody();
    }
}
