<?php

namespace App\Services\ERP;

use App\Helper;
use Hashids\Hashids;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ClientException;
use Illuminate\Support\Facades\Cache;
use LogicException;

class WayfairService
{
    protected static $accessTokenKey = 'wayfair_access_token';

    const CLIENT_ID = 'MH1hqnFPpDz12lxub91-_Q';
    const CLIENT_SECRET = 'l8nHMwt9Hwy3yNGKn_JoKN7xoY80-piXHd1XCJeCj_fYQg7Sx-2c-SehvSfIC571DXPO8-BG1QzGXnxqncXVpA';

    const API_URL = 'https://sandbox.api.wayfair.com/v1/graphql';
    const AUTH_URL = 'https://sso.auth.wayfair.com/oauth/token';

    protected $client;

    public function __construct()
    {
        $this->client = new Client();
    }

    public function getHeader($force = false)
    {
        $token = '';
        if (Cache::has(static::$accessTokenKey) && $force == false) {
            $token = Cache::get(static::$accessTokenKey);
        } else {
            $token = $this->getToken();
        }

        return [
            'Content-Type' => 'application/json',
            'Cache-Control: no-cache',
            'Authorization' => "Bearer {$token}"
        ];
    }

    public function getToken()
    {
        try {
            $response = $this->client->post(
                static::AUTH_URL,
                [
                    'headers' => ['Content-Type' => 'application/json'],
                    'body' => json_encode([
                        'client_id' => static::CLIENT_ID,
                        'client_secret' => static::CLIENT_SECRET,
                        'audience' => 'https://sandbox.api.wayfair.com/',
                        'grant_type' => 'client_credentials'
                    ])
                ]
            );
        } catch (ClientException $exception) {
            $message = $exception->getMessage();
            $requestBody = $exception->getRequest()->getBody();
            $responseBody = $exception->getResponse()->getBody();
            \Log::error("[Wayfair] Get token error: {$message}, Request: {$requestBody}, Response: {$responseBody}");
            return null;
        }

        $json = json_decode((string) $response->getBody(), true);
        Cache::put(static::$accessTokenKey, $json['access_token'], $json['expires_in'] / 60);

        return $json['access_token'];
    }

    public function getDropshipPurchaseOrders()
    {
        $query = 'query getDropshipPurchaseOrders {getDropshipPurchaseOrders(limit: 10,hasResponse: false) {poNumber,poDate,estimatedShipDate,customerName,customerAddress1,customerAddress2,customerCity,customerState,customerPostalCode,orderType,shippingInfo {shipSpeed,carrierCode},packingSlipUrl,warehouse {id,name,address {name,address1,address2,address3,city,state,country,postalCode}},products {partNumber,quantity,price,event {id,type,name,startDate,endDate}},shipTo {name,address1,address2,address3,city,state,country,postalCode,phoneNumber}}}';
        $graphQLPayload = "{\"query\": \"{$query}\", \"variables\": null}";

        try {
            $response = $this->client->post(
                static::API_URL,
                [
                    'headers' => $this->getHeader(),
                    'body' => $graphQLPayload
                ]
            );
        } catch (ClientException $exception) {
            $message = $exception->getMessage();
            $requestBody = $exception->getRequest()->getBody();
            $responseBody = $exception->getResponse()->getBody();
            \Log::error("[Wayfair] Get order error: {$message}, Request: {$requestBody}, Response: {$responseBody}");
            return null;
        }

        return json_decode((string) $response->getBody(), true);
    }
}
