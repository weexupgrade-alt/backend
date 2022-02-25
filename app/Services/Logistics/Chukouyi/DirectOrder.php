<?php

namespace App\Services\Logistics\Chukouyi;

use App\ShippingChannel;
use App\ShippingOrderInterface;
use App\DimensionWithUnit;
use App\WeightConverter;
use App\Exceptions\LogicException;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ClientException;
use Illuminate\Support\Facades\Cache;
use App\Services\Logistics\Carrier;
use App\Helper;

abstract class DirectOrder extends Carrier
{
    protected static $accessTokenKey = null;
    protected static $refreshTokenKey = null;

    protected static $shippingChannelKey = null;
    protected static $shippingChannelName = null;

    protected $client;

    public function __construct(ShippingOrderInterface $order, array $params = [])
    {
        parent::__construct($order, $params);

        $this->client = new Client([
            'base_uri' => 'https://openapi.chukou1.cn'
        ]);
    }

    const ENDPOINTS = [
        'create_order' => '/v1/directExpressOrders',
        'cancel_order' => '/v1/directExpressOrders/{packageId}/cancel?idType=PackageId',
        'get_label' =>    '/v1/directExpressOrders/label',
        'order_status' => '/v1/directExpressOrders/{packageId}/status'
    ];

    public function getLabel()
    {
        $response = $this->getLabelData();
        return $this->resolveResponse($response);
    }

    public function resolveResponse($response)
    {
        $base64PdfContent = $response['LabelBase64'];
        if (empty($base64PdfContent)) {
            return null;
        }

        $image = base64_decode($base64PdfContent);
        $im = new \Imagick();
        $im->setResolution(530, 532);
        $im->readimageblob($image);
        $im->setImageFormat('jpeg');
        $base64ImageContent = base64_encode($im->getImageBlob());

        $base64ImageUrl = $this->uploadBase64Image($base64ImageContent);

        return [
            'labelUrl' => $base64ImageUrl,
            'trackingNumber' => $response['TrackingNumber'],
            'totalCharge' => null,
        ];
    }

    public static function getTokenHeader($force = false)
    {
        $token = '';
        if (Cache::has(static::$accessTokenKey) && $force == false) {
            $token = Cache::get(static::$accessTokenKey);
        } else {
            $refreshToken = Cache::get(static::$refreshTokenKey);
            $token = static::setToken('refresh_token', $refreshToken, 'refresh_token');
        }

        return [
            'Content-Type' => 'application/json; charset=utf-8',
            'Authorization' => "Bearer {$token}"
        ];
    }

    public static function getAccessToken()
    {
        return Cache::get(static::$accessTokenKey);
    }

    public static function setToken($field, $value, $type)
    {
        $params = [
            'client_id' => config('services.' . static::$shippingChannelName . '.client_id'),
            'client_secret' => config('services.' . static::$shippingChannelName . '.secret_id'),
            'redirect_uri' => url('/') . config('services.' . static::$shippingChannelName . '.redirect_uri'),
            'grant_type' => $type,
            $field => $value,
        ];

        $client = new Client([
            'base_uri' => 'https://openapi.chukou1.cn'
        ]);
        $response = $client->request('POST', 'oauth2/token?' . http_build_query($params));

        $data = json_decode((string) $response->getBody(), true);

        $accessToken = $data['AccessToken'];
        // 出口易默认30天失效一次 设置Token失效时间为15天
        $accessTokenExpiresIn = $data['AccessTokenExpiresIn'] / 2;

        $refreshToken = $data['RefreshToken'];
        $refreshTokenExpiresIn = $data['RefreshTokenExpiresIn'];

        Cache::put(static::$accessTokenKey, $accessToken, $accessTokenExpiresIn);
        Cache::put(static::$refreshTokenKey, $refreshToken, $refreshTokenExpiresIn);

        return $accessToken;
    }

    public static function getTrackingData($trackingNumber)
    {
        $client = new Client([
            'base_uri' => 'https://openapi.chukou1.cn'
        ]);

        $response = $client->request(
            'GET',
            "v1/trackings/{$trackingNumber}",
            [
                'headers' => static::getTokenHeader()
            ]
        );

        return json_decode((string) $response->getBody(), true);
    }

    protected function getLabelData()
    {
        $this->sendCreateOrderRequest();

        // TODO 出口易订单有延迟，需要重试机制
        $handleTimes = 30;
        $statusData = null;

        for ($i = 0; $i < $handleTimes; $i++) {
            $statusData = $this->sendOrderStatusRequest();

            if (is_null($statusData)) {
                continue;
            }

            if (isset($statusData['Status']) && $statusData['Status'] === 'Created' && isset($statusData['TrackingNumber'])) {
                break;
            }

            if (!empty($statusData['CreateFailedReason'])) {
                if (isset($statusData['HandleStatus']) && $statusData['HandleStatus'] == 'Submitted') {
                    $this->sendCancelOrderRequest();
                }

                if (isset($statusData['CreateFailedReason']['ExtendMessage'])) {
                    throw new LogicException($statusData['CreateFailedReason']['ExtendMessage'], 400);
                }

                throw new LogicException("提交数据有误，创建失败", 400);
            }

            sleep(2);
        }

        if (!isset($statusData['TrackingNumber']) || !$statusData['TrackingNumber']) {
            throw new LogicException("获取Tracking失败, 已尝试{$handleTimes}次", 400);
        }

        $labelData = $this->sendGetLabelRequest();

        return [
            'LabelBase64' => isset($labelData['Label']) ? $labelData['Label'] : null,
            'TrackingNumber' => isset($statusData['TrackingNumber']) ? $statusData['TrackingNumber'] : null,
        ];
    }

    protected function sendCancelOrderRequest()
    {
        $cancelOrderUrl = str_replace('{packageId}', $this->order->orderId, static::ENDPOINTS['cancel_order']);

        try {
            $response = $this->client->request(
                'GET',
                $cancelOrderUrl,
                [
                    'headers' => $this->getTokenHeader()
                ]
            );
        } catch (ClientException $exception) {
            $message = $exception->getMessage();
            $requestBody = json_encode($exception->getRequest());
            $responseBody = $exception->getResponse()->getBody();
            \Log::info("Cancel order error: {$message}, Request: {$requestBody}, Response: {$responseBody}");
            return null;
        }
        \Log::info("Cancel order succeed: Request: {$cancelOrderUrl}, Response: code {$response->getStatusCode()}, {$response->getBody()}");
    }

    protected function sendCreateOrderRequest()
    {
        $createOrderRequestJson = json_encode($this->createOrderRequest());
        Helper::WriteLog('zipto_sales', "[" . static::class . "] Create Order request: {$createOrderRequestJson}");

        try {
            $response = $this->client->request(
                'POST',
                static::ENDPOINTS['create_order'],
                [
                    'body' => $createOrderRequestJson,
                    'headers' => $this->getTokenHeader()
                ]
            );
        } catch (ClientException $exception) {
            $message = $exception->getMessage();
            $requestBody = json_encode($exception->getRequest());
            $responseBody = $exception->getResponse()->getBody();
            Helper::WriteLog('zipto_sales', "[" . static::class . "] Create order error: {$message}, Request: {$requestBody}, Response: {$responseBody}");
            return null;
        }
        Helper::WriteLog('zipto_sales', "[" . static::class . "] Create order successed: Request: {$createOrderRequestJson}, Response: code {$response->getStatusCode()}, {$response->getBody()}");
    }

    protected function sendGetLabelRequest()
    {
        $getLabelRequestJson = json_encode($this->getLabelRequest());
        Helper::WriteLog('zipto_sales', "[" . static::class . "] Get Label request: {$getLabelRequestJson}");

        try {
            $getLabelResult = $this->client->request(
                'POST',
                static::ENDPOINTS['get_label'],
                [
                    'body' => $getLabelRequestJson,
                    'headers' => $this->getTokenHeader()
                ]
            );
        } catch (ClientException $exception) {
            $message = $exception->getMessage();
            $requestBody = json_encode($exception->getRequest());
            $responseBody = $exception->getResponse()->getBody();
            Helper::WriteLog('zipto_sales', "[" . static::class . "] Get Label error: {$message}, Request: {$requestBody}, Response: {$responseBody}");
            return null;
        }

        Helper::WriteLog('zipto_sales', "[" . static::class . "] Get Label successed: Request: {$getLabelRequestJson}, Response: code {$getLabelResult->getStatusCode()}, {$getLabelResult->getBody()}");
        return json_decode((string) $getLabelResult->getBody(), true);
    }

    protected function sendOrderStatusRequest()
    {
        $orderStatusUrl = str_replace('{packageId}', $this->order->orderId, static::ENDPOINTS['order_status']);

        try {
            $orderStatusResult = $this->client->request(
                'GET',
                $orderStatusUrl,
                [
                    'headers' => $this->getTokenHeader()
                ]
            );
        } catch (ClientException $exception) {
            $message = $exception->getMessage();
            $requestBody = json_encode($exception->getRequest());
            $responseBody = $exception->getResponse()->getBody();
            Helper::WriteLog('zipto_sales', "[" . static::class . "] Get Order Status error: {$message}, Request: {$requestBody}, Response: {$responseBody}");
            return null;
        }

        Helper::WriteLog('zipto_sales', "[" . static::class . "] Get order status succeed: Request: {$this->order->orderId}, Response: code {$orderStatusResult->getStatusCode()}, {$orderStatusResult->getBody()}");
        return json_decode((string) $orderStatusResult->getBody(), true);
    }

    protected function getLabelRequest()
    {
        return [
            'PackageIds' => [
                $this->order->orderId,
            ],
            'PrintFormat' => 'ClassicLabel',
            'PrintContent' => 'AddressCostomsSplit',
            'CustomPrintOptions' => $this->customPrintOptions(),
            'IdType' => 'PackageId',
        ];
    }

    protected function createOrderRequest()
    {
        $orderLength = $this->order->length;
        $orderWidth = $this->order->width;
        $orderHeight = $this->order->height;

        return [
            'Location' => $this->getLocation(),
            'Package' => [
                'PackageId' => $this->order->orderId,
                'ServiceCode' => $this->serviceCode(),
                'ShipToAddress' => $this->shipToAddress(),
                'Weight' => intval($this->order->weightG()),
                'Length' => (string)DimensionWithUnit::dimensionInUnit($orderLength, 'in'),
                'Width' => (string)DimensionWithUnit::dimensionInUnit($orderWidth, 'in'),
                'Height' => (string)DimensionWithUnit::dimensionInUnit($orderHeight, 'in'),
                'Skus' => $this->skus(),
                "Remark" => "remark",
                "SubmitLater" => false
            ]
        ];
    }

    protected function getLocation()
    {
        // IL1 - CH、CA1 - ON、NC1 - NC、GA1 - GA
        $warehouse = 'CH';
        $warehouseId = $this->order->warehouse_id;

        switch ($warehouseId) {
            case 1:
                $warehouse = "CH";
                break;
            case 2:
                $warehouse = "ON";
                break;
            case 3:
                $warehouse = "NC";
                break;
            case 4:
                $warehouse = "GA";
                break;
            default:
                $warehouse = 'CH';
        }

        return $warehouse;
    }

    protected function serviceCode()
    {
        return $this->params['Service']['Code'];
    }

    protected function skus()
    {
        if (isset($this->order->order_type) && $this->order->order_type == 'direct_order') {
            return [[
                'Sku' => '800000830',
                'Quantity' => 1,
                'Weight' => 500,
                'DeclareValue' => 5,
                'DeclareNameEn' => 'umbrella',
                'DeclareNameCn' => '遮阳伞',
                'ProductName' => '遮阳伞'
            ]];
        }
        return array_map(function ($item) {
            return [
                'Sku' => $item->commodity->SKU,
                'Quantity' => intval($item->count),
                'Weight' => ceil($item->commodity->weight),
                'DeclareValue' => floatval($item->commodity->declareValue),
                'DeclareNameEn' => substr($item->commodity->declareEnglishName, 0, 50),
                'DeclareNameCn' => $item->commodity->declareChineseName,
                'ProductName' => $item->commodity->declareChineseName
            ];
        }, $this->order->shipItems()->all());
    }

    protected function shipToAddress()
    {
        $address = $this->order->shipToAddress();
        $contact = $address->contact_name ?? $address->company_name;

        if (!$contact) {
            $contact = 'Amazon';
        }

        $shipToAddress = [
            'Country' => $address->country ?? 'US',
            'Province' => $address->state,
            'City' => $address->city,
            'Street1' => $address->street1,
            'Postcode' => substr($address->postal_code, 0, 5),
            'Contact' => $contact,
            'Name'   =>  $address->order->warehouse_code,
            'Phone' => $address->phone ?? '0000000000'
        ];

        if ($address->street2) {
            $shipToAddress['Street2'] = $address->street2;
        }

        if ($address->email) {
            $shipToAddress['Email'] = $address->email;
        }

        return $shipToAddress;
    }

    protected function customPrintOptions()
    {
        return [
            'Custom' // TODO
        ];
    }

    /**
     * 计算渠道额外的价格
     * @param bool $withOverResults
     * @return mixed
     */
    public function extraPrice($params, $withOverResults = false)
    {
        if ($withOverResults) {
            return [
                "extra_price" => 0,
                "over_long_weight" => 0,
                "over_long" => false,
                "over_weight" => false,
            ];
        }

        return 0;
    }

    // TODO
    public function getLabelAsync()
    {
    }

    public function getChargeAsync()
    {
    }

    public function voidShipping()
    {
        return false;
    }
}
