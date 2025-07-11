<?php

namespace App\Services\External\EBay;

use App\Exceptions\LogicException;
use App\OutboundOrder;
use Carbon\Carbon;
use GuzzleHttp\Client;
use App\Helper;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Redis;

class EBayService
{
    public const CARRIER_MAP = [
        'ZIPTO_EXP' => 'USPS',
        'ZIPTO_EXP_PLUS' => 'USPS',
        'DHL_EC_EXP_PLUS' => 'USPS',
        'DHL_EC_MAX' => 'USPS',
        'DHL_EC_EXP' => 'USPS',
        'UPS_GRD' => 'UPS',
        'UPS_2_DAY_AIR' => 'UPS',
        'FedEx_GRD' => 'FedEx',
    ];

    public const PRODUCT_MAP = [
        'ZIPTO_EXP' => 'USPS Lightweight Parcel',
        'ZIPTO_EXP_PLUS' => 'USPS Parcel Select',
        'DHL_EC_EXP' => 'DHL eCommerce Expedited',
        'DHL_EC_EXP_PLUS' => 'DHL eCommerce Expedited Plus',
        'DHL_EC_MAX' => 'DHL eCommerce Expedited Max',
        'UPS_GRD' => 'UPS Ground',
        'UPS_2_DAY_AIR' => 'UPS 2nd Day Air',
        'FedEx_GRD' => 'FedEx Ground',
    ];


    protected $clinet;

    public const EBAY_ACCESS_TOKEN_KEY = Helper::REDIS_KEY_PREFIX . 'ebay_access_token';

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
            throw new LogicException(Helper::trans("exceptions.common.message", [
                'message' => $response->getBody()
            ]), $response->getStatusCode());
        }
        $response = json_decode($response->getBody(), true);
        if (isset($response['access_token']) && isset($response['expires_in'])) {
            Redis::connection()->client()->setex($this->getAccessTokenKey(), $response['expires_in'], $response['access_token']);
        }
        return $response['access_token'];
    }

    public function buildEabyParams(OutboundOrder $order, $ebayParams)
    {
        foreach ($order->items as $item) {
            $commodity = $item->commodity;
            $params[] = [
                'ebayItemID' => $ebayParams['ebayItemID'],
                'ebayTransactionID' => $ebayParams['ebayTransactionID'],
                'lastMileCarrier' => self::CARRIER_MAP[$order->shipping_channel_key],
                'lastMileProduct' => self::PRODUCT_MAP[$order->shipping_channel_key],
                'lastMileTrackingNum' => $order->tracking_no,
                'lastMileShippingFee' => '0.0',
                'whVendor' => 'ZIPTO',
                'whVendorAppID' => 'PacificA-ZIPTOWMS-PRD-3800100eb-cb149780',
                'currency' => 'USD',
                'warehouse' => "{$order->warehouse->country} {$order->warehouse->state}",
                'parcelID' => $order->tracking_no,
                // 'packageWeight' => $order->actual_weight,
                // 'packageLength' => $order->actual_length,
                // 'packageHeight' => $order->actual_height,
                // 'packageWidth' => $order->actual_width,
                'packageWeight' => $order->weight / 1000,
                'packageLength' => $order->length,
                'packageHeight' => $order->height,
                'packageWidth' => $order->width,
                'itemWeight' => $commodity->weight / 1000,
                'itemLength' => $commodity->length,
                'itemHeight' => $commodity->height,
                'itemWidth' => $commodity->width,
                'skuNo' => $commodity->SKU,
                'skuInvQty' => $item->count,
                'skuProdName' => $commodity->declareEnglishName,
                'skuQuantity' => $item->count,
                'outboundID' => $order->orderId,
                'outboundOrderTime' => $order->created_at->timezone("GMT")->toDateTimeString(),
                'outboundOrderStatus' => 'active',
                'outboundTime' => Carbon::parse($order->scan_order_at)->timezone("GMT")->toDateTimeString(),
                'ext2' => json_encode([
                    'timezone' => 'GMT',
                    // 'is_testing' => app()->environment() == 'local' ? 'Y' : 'N',
                    // 'is_testing' => 'Y',
                ]),
            ];
        }
        return $params;
    }

    public function syncEbayOrder($params)
    {
        $response = Http::withHeaders([
            'Authorization' => 'Bearer ' . $this->getAccessToken(),
            'Content-Type' => 'application/json'
        ])->post("http://gccbtapi.ebay.com.hk/gccbtapi/v1/warehouse_vendor/add", $params)->json();
        Helper::writeLog("syncEbay", ['request' => $params, 'response' => $response]);
        return $response;
    }
}
