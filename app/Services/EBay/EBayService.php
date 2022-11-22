<?php

namespace App\Services\EBay;

use App\Exceptions\LogicException;
use App\OutboundOrder;
use App\WarehousesStorageCommodity;
use GuzzleHttp\Client;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Redis;

class EBayService
{
    protected $clinet;

    const EBAY_ACCESS_TOKEN_KEY = 'ebay_access_token';

    public function __construct()
    {
        $this->clinet = new Client([
            'base_uri' => 'https://api.ebay.com'
        ]);
    }

    protected function getAccessTokenKey()
    {
        return self::EBAY_ACCESS_TOKEN_KEY;
    }

    public function getAccessToken()
    {
        $redis = Redis::connection()->client();
        if ($accessToken = $redis->get($this->getAccessTokenKey())) {
            return $accessToken;
        }
        $config = config('ebay');
        $clientID = $config['client_id'];
        $clientSecret = $config['client_secret'];
        $response = $this->clinet->request('POST', '/identity/v1/oauth2/token', [
            'headers' => [
                'Authorization' => "Basic " . base64_encode("$clientID:$clientSecret"),
            ],
            'form_params' => [
                'grant_type' => 'client_credentials',
                'scope' => 'https://api.ebay.com/oauth/scope/outbound.order@partner'
            ]
        ]);
        if ($response->getStatusCode() != 200) {
            throw new LogicException($response->getBody(), $response->getStatusCode());
        }
        $response = json_decode($response->getBody(), true);
        if (isset($response['access_token']) && isset($response['expires_in'])) {
            Redis::connection()->client()->setex($this->getAccessTokenKey(), $response['expires_in'], $response['access_token']);
        }
        return $response['access_token'];

    }

    public function syncEbayOrder(OutboundOrder $order)
    {
        $item = $order->items[0];
        $commodity = $item->commodity;
        // dd($order->getShippingChannel()->getAttribute('name'));
        $channel = $order->getShippingChannel();
        $params = [[
            'ebayItemID' => '403963692987',
            'ebayTransactionID' => '1105344172027',
            'lastMileCarrier' => $channel->getAttribute('name'),
            'lastMileProduct' => $channel->getAttribute('name'),
            'lastMileTrackingNum' => $order->tracking_no,
            'lastMileShippingFee' => '0.0',
            'whVendor' => 'ZIPTO',
            'whVendorAppID' => 'PacificA-ZIPTOWMS-PRD-3800100eb-cb149780',
            'currency' => 'USD',
            'warehouse' => "{$order->warehouse->country} {$order->warehouse->state}",
            'parcelID' => $order->tracking_no,
            'packageWeight' => $order->actual_weight,
            'packageLength' => $order->actual_length,
            'packageHeight' => $order->actual_height,
            'packageWidth' => $order->actual_width,
            'itemWeight' => $order->weight,
            'itemLength' => $order->length,
            'itemHeight' => $order->height,
            'itemWidth' => $order->width,
            'skuNo' => $commodity->SKU,
            'skuInvQty' => WarehousesStorageCommodity::where('commodity_id', $commodity->id)
                ->where('mounted_count', '>', 0)
                ->sum('mounted_count'),
            'skuProdName' => $commodity->declareEnglishName,
            'skuQuantity' => $commodity->getAvailableStock(),
            'outboundID' => $order->orderId,
            'outboundOrderTime' => $order->created_at,
            'outboundOrderStatus' => 'active',
            'outboundTime' => $order->scan_order_at,
            'ext2' => json_encode([
                'timezone' => 'UTC8',
                'is_testing' => app()->environment() == 'local' ? 'Y' : 'N',
            ]),
        ]];
        //TODO::测试
        $params[0]['outboundOrderTime'] = '2022-11-01 01:09:51';
        $params[0]['packageLength'] = '1';
        $params[0]['packageHeight'] = '1';
        $params[0]['packageWidth'] = '1';
        // dd($params,json_encode($params));
        $response = Http::withHeaders([
            'Authorization' => 'Bearer ' . $this->getAccessToken(),
            'Content-Type' => 'application/json'
        ])->post("http://gccbtapi.ebay.com.hk/gccbtapi/v1/warehouse_vendor/add", $params)->json();
        // [
        //     'headers' => [
        //         'Authorization' => 'Bearer ' . $this->getAccessToken(),
        //         'Content-Type' => 'application/json'
        //     ],
        //     'body' => json_encode($params)
        // ]);
        dd($response);
    }
}
