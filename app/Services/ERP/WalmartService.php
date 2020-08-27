<?php

namespace App\Services\ERP;

use App\Helper;
use Hashids\Hashids;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ClientException;

class WalmartService
{
    const SVC_NAME = 'Drop Ship Vendor Services';
    const CONSUMER_ID = '237368d9-87f4-438b-b330-cb56f704fdaf';
    const CONSUMER_CHANNEL_TYPE = 'd62e611e-606e-41b9-96cf-38ee37331c47';
    const PRIVATE_KEY = 'MIICdgIBADANBgkqhkiG9w0BAQEFAASCAmAwggJcAgEAAoGBAJYF8bQzPOjLYsQ9GzwQjG9vprnorD9QxUsCY0hARwWkdADVZC/MKG5RCtBluOkjPbYyle1b8WNLoMh3rllNGWnZGsfpHPuZnU8OTjg4O+o7sjN9DLgh4VmbYWck5ji2y6RfCniinCtpqA+2i4cPZe3MLfECShJzkr0FVQAjn/lpAgMBAAECgYA4qJALPVqglMd9U5KokZtoLqOqDKyY0PliBcnXLKdmAyDoe671ukX+u864u+Ik8nFJETu8RAAbPyG+9Cw9f7e7whUyU8oG0WtPH4C7H7jnMBRxCm1KHvhMZoMbemq2QzFZQ9UGxLDGUkPT/BAViYmOCg6roDugFC1ePrDQrfHrAQJBAO8E+TxYNa7f9AAlznivES8H6Vt+7Hfin2Tb5VsV10aERyYBixIfou2MIlfdKVURM4UhBD70CTKMAUUUVf7ksskCQQCgrmdpDJwDRaExeG42NHphSQXJKLfK3F0zP3QujZFru1s5h0BaUyaOhKMo6tsxS56tERC6CPzgHjKE7Keh8sGhAkBUUD7S6JLXQyzBOJTiwW6gVnwcyGMFzy1G2MLJJKUxvMuUPoseM4a3oO0kbWF9Hno8Be+HfXIZIIX6JjhHl8jxAkARbBemWkmoSSp7NLWuhu4mEkbgUtvq0Q4B+oVcbtkvtzbi+/lMUevCVDtkumJd6/ceiNUpdsQEgQG1S/u5IZtBAkEAsu9cmmbrh2ajBBDsnkHvdDcLRSbgDtxq1oazdmRYzA25phsSzoughcZOK0T1GA4AKOtcjVj4oVS6hEsjyI4GWg==';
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
