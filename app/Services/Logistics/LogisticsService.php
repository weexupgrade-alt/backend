<?php

namespace App\Services\Logistics;

use App\Exceptions\LogicException;
use App\Helper;
use App\ShippingOrderInterface;

class LogisticsService extends Carrier
{
    public const CHANNEL_NAME = null;

    protected $endpoints = [];

    public function __construct(ShippingOrderInterface $order, $params = [])
    {
        parent::__construct($order, $params);

        $this->endpoints = [
            'get_label' => config('services.logistics.server_uri') . '/v1/label/' . static::CHANNEL_NAME,
            'get_international_label' => config('services.logistics.server_uri') . '/v1/international_label/' . static::CHANNEL_NAME,
        ];
    }

    public function getLabel()
    {
        $response = $this->sendGetLabelRequest();
        return static::resolveResponse($response);
    }

    public static function getTrackingStatus($channel, $warehouseId, $tracking)
    {
        $url = config('services.logistics.server_uri') . '/v1/' . $channel . '/track';
        $requestJson = json_encode([
            'tracking' => $tracking,
            'meta' => [
                'warehouse_id' => $warehouseId,
            ]
        ]);

        $response = static::postRequest(
            $url,
            ['Content-Type: application/json'],
            $requestJson
        );

        return static::resolveResponse($response);
    }

    /**
     * 新的获取物流状态接口
     */
    public static function getTrackingStatusV2($company, $warehouseId, $tracking)
    {
        $url = config('services.logistics.server_uri') . '/v1/tracking-status/' . $company;
        $requestJson = json_encode([
            'tracking' => $tracking,
            'meta' => [
                'warehouse_id' => $warehouseId,
            ]
        ]);
        $response = static::postRequest(
            $url,
            ['Content-Type: application/json'],
            $requestJson
        );

        return static::resolveResponse($response);
    }

    public static function resolveResponse($response)
    {
        $responseArray = json_decode($response, true);
        Helper::writeLog('get-label', '获取label结果' . $response);

        if (empty($responseArray)) {
            throw new LogicException("服务不可用，请联系物流渠道");
        }

        if (isset($responseArray['errors'])) {
            throw new LogicException($responseArray['errors']);
        }

        return $responseArray;
    }

    protected function sendGetLabelRequest()
    {
        $request = $this->getLabelRequest();
        $requestJson = json_encode($request);

        $url = $this->endpoints['get_label'];

        if ($this->isInternationalShipping()) {
            $url = $this->endpoints['get_international_label'];
        }

        Helper::writeLog('get-label', $this->order->getOrderId() . '；获取label请求参数：' . $requestJson . '；url:' . $url);

        $result = $this->sendPostRequest(
            $url,
            ['Content-Type: application/json'],
            $requestJson
        );

        return $result;
    }

    protected function getLabelRequest()
    {
        $requestBody = [
            'shipFrom' => $this->getShipFrom(),
            'shipTo' => $this->getShipTo(),
            'package' => $this->getPackage(),
            'payment' => $this->getPayment(),
            'meta' => $this->getMeta()['default'],
        ];

        return $requestBody;
    }

    protected function getShipFrom()
    {
        $shipFrom = $this->order->shipFromAddress();

        return [
            "name" => $shipFrom->contact_name,
            "address1" => $shipFrom->street1,
            "address2" => $shipFrom->street2,
            "city" => $shipFrom->city,
            "state" => $shipFrom->state,
            "country" => $shipFrom->country ?: 'US',
            "postalCode" => $shipFrom->postal_code,
            "meta" => $this->getMeta()['shipFrom'],
        ];
    }

    protected function getShipTo()
    {
        $shipTo = $this->order->shipToAddress();

        $address = [
            "name" => $shipTo->contact_name,
            "companyName" => $shipTo->company_name ?? '',
            "address1" => $shipTo->street1,
            "address2" => $shipTo->street2,
            'country' => $shipTo->country ?: 'US',
            "city" => $shipTo->city,
            "state" => $shipTo->state,
            "postalCode" => $shipTo->postal_code,
            "meta" => $this->getMeta()['shipTo'],
        ];

        if ($this->isInternationalShipping()) {
            $address['address3'] = $shipTo->street3;
        }

        return $address;
    }

    protected function getPackage()
    {
        return [
            "packageId" => $this->getPackageId(),
            "packageDescription" => mb_substr($this->getPackageDescription(), 0, 50),
            "packageCount" => $this->getPackageCount(),
            "items" => $this->getPackageItems(),
            "weight" => $this->getPackageWeight(),
            "dimensions" => $this->getPackageDimensions(),
            "meta" => $this->getMeta()['package'],
        ];
    }

    protected function getReferences()
    {
        $res = [];
        $references = $this->order->references();

        if (isset($references[0])) {
            $res['reference1'] = $references[0];
        }

        if (isset($references[1])) {
            $res['reference2'] = $references[1];
        }

        return $res;
    }

    protected function getPackageDimensions()
    {
        if ($this->order->getOrderType() == \App\OutboundOrder::class) {
            $totalCount = 0;
            foreach ($this->order->shipItems() as $item) {
                $totalCount += intval($item->count);
            }

            if ($totalCount > 1) {
                return [];
            }
        }

        // 大宗长度单位为in，非厘米（cm），需要子类中重写当前方法完成单位转换
        if ($this->order->getOrderType() == \App\BulkOutboundOrder::class) {
            throw new LogicException("BulkOutboundOrder dimensions transform required.");
        }

        return [
            "length" => $this->order->length,
            "width" => $this->order->width,
            "height" => $this->order->height,
            "units" => "cm"
        ];
    }

    protected function getPackageWeight()
    {
        return [
            "units" => $this->getPackageWeightUnits(),
            "value" => $this->order->weight
        ];
    }

    protected function getPackageWeightUnits()
    {
        return 'g';
    }

    protected function getPackageTotalValue()
    {
        $total = 0;
        foreach ($this->order->shipItems() as $item) {
            $total += $item->commodity->declareValue ?: 0;
        }

        return $total;
    }

    protected function getPayment()
    {
        return [];
    }

    public function setBillThirdPartyInApi($key = null)
    {
    }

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
