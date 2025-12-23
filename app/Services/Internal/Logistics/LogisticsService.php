<?php

namespace App\Services\Internal\Logistics;

use App\TransferOrderDeliveryBoxShippingAdapter;
use App\Exceptions\LogicException;
use App\Helper;
use App\OutboundOrder;
use App\ReturnOrder;
use App\Services\Internal\Notify\Feishu;
use App\ShippingOrderInterface;

class LogisticsService extends Carrier
{
    public const CHANNEL_NAME = null;

    // 取得 label 时的重量系数: https://github.com/zipto/backend-app/issues/2272
    public const LABEL_WEIGHT_COEFFICIENT = 0.9;

    protected $endpoints = [];

    public function __construct($shippingChannel, ShippingOrderInterface $order, $params = [])
    {
        parent::__construct($shippingChannel, $order, $params);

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

    /**
     * 新的获取物流状态接口
     */
    public static function getTrackingStatusV2($company, $warehouseId, $tracking)
    {
        $url = config('services.logistics.server_uri') . '/v2/tracking-status/' . $company;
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
        // @codingStandardsIgnoreLine
        Helper::writeLog('get-label', '获取label结果' . $response);

        if (empty($responseArray)) {
            throw new LogicException(Helper::trans('logistics-service.resolve-response.service-unavailable'));
        }

        if (isset($responseArray['errors'])) {
            throw new LogicException(Helper::trans("exceptions.common.message", ['message' => $responseArray['errors']]));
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

        // @codingStandardsIgnoreLine
        Helper::writeLog('get-label', $this->order->getOrderId() . '；获取label请求参数：' . $requestJson . '；url:' . $url);

        $result = $this->sendPostRequest(
            $url,
            ['Content-Type: application/json'],
            $requestJson
        );

        return $result;
    }

    /**
     * 获取 label 请求参数
     * @param bool $saveLabelWeight 是否保存 label 重量 「默认 true」
     * @return array
     */
    protected function getLabelRequest(bool $saveLabelWeight = true): array
    {
        $requestBody = [
            'shipFrom' => $this->getShipFrom(),
            'shipTo' => $this->getShipTo(),
            'package' => $this->getPackage($saveLabelWeight),
            'payment' => $this->getPayment(),
            'meta' => $this->getMeta()['default'],
            'labelMd5Suffix' => $this->getLabelMd5Suffix(),
        ];

        return $requestBody;
    }

    /**
     * 获取 label 信息，用于计算 MD5 签名
     * @return array
     */
    public function getLabelInfoForMd5()
    {
        // @wangdeer 校验 label 一致性时，不保存重量「因为获取 label 时已经保存过了，如果再保存会导致 updating 事件循环调用，造成死循环」
        $labelInfo = $this->getLabelRequest(false);
        // 因为 meta 信息是不固定的，所以 MD5 加密时，过滤掉 meta 信息
        unset($labelInfo['meta']);
        // 过滤掉 labelMd5Suffix 信息
        unset($labelInfo['labelMd5Suffix']);
        return $labelInfo;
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

    /**
     * 获取包裹信息
     * @param bool $saveLabelWeight 是否保存 label 重量 「默认 true」
     * @return array
     */
    protected function getPackage(bool $saveLabelWeight = true)
    {
        return [
            "packageId" => $this->getPackageId(),
            "packageDescription" => mb_substr($this->getPackageDescription(), 0, 50),
            "packageCount" => $this->getPackageCount(),
            "items" => $this->getPackageItems(),
            "weight" => $this->getPackageWeight($saveLabelWeight),
            "dimensions" => $this->getPackageDimensions(),
            "meta" => $this->getMeta()['package'],
        ];
    }

    /**
     * 获取 label md5 后缀
     * @return string
     */
    protected function getLabelMd5Suffix()
    {
        /** @var OutboundOrder|ReturnOrder|\App\OutboundOrderDeliveryBox $this->order */
        return $this->order->label_md5 ?? '';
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

        return [
            "length" => $this->order->length,
            "width" => $this->order->width,
            "height" => $this->order->height,
            "units" => "cm"
        ];
    }

    /**
     * 获取包裹重量
     * @param bool $saveLabelWeight 是否保存 label 重量 「默认 true」
     * @return array
     */
    protected function getPackageWeight(bool $saveLabelWeight = true)
    {
        $labelWeight = $this->order->weight * self::LABEL_WEIGHT_COEFFICIENT;
        //三方直连的订单 0.9那个系数变成1 也就是没系数 所有渠道都生效
        /** @psalm-suppress NoInterfaceProperties */
        if ($this->order->order_type == \App\OutboundOrder::TYPE_BILL_TO_THIRD) { /** @phpstan-ignore-line */
            $labelWeight = $this->order->weight; /** @phpstan-ignore-line */
        }

        // @wangdeer 校验 label 一致性时，不保存重量「因为获取 label 时已经保存过了，如果再保存会导致 updating 事件循环调用，造成死循环」
        if ($saveLabelWeight) {
            $this->saveLabelWeight($labelWeight);
        }
        return [
            "units" => $this->getPackageWeightUnits(),
            "value" => $labelWeight
        ];
    }

    // 保存提交渠道时的重量
    protected function saveLabelWeight($labelWeight)
    {
        $data = ['label_weight' => $labelWeight];
        if ($this->order instanceof ReturnOrder) { // 退件订单，没有 meta 字段，保存在 extend_info 中
            $this->order->extend_info = $this->order->extend_info ? array_merge($this->order->extend_info, $data) : $data;
            $this->order->save();
        } elseif ($this->order instanceof TransferOrderDeliveryBoxShippingAdapter) {
            // 大宗订单，是按照箱子来取 label , 但是这里的 order 会是 TransferOrderDeliveryBoxShippingAdapter 的实例
            // 需要从中再找到 box 来保存 label
            $box = $this->order->box;
            $box->meta = $box->meta ? array_merge($box->meta, $data) : $data;
            $box->save();
        } elseif ($this->order instanceof OutboundOrder) {
            $this->order->meta = $this->order->meta ? array_merge($this->order->meta, $data) : $data;
            $this->order->save();
        } else {
            // @codingStandardsIgnoreStart
            Feishu::sendNotifyText("发现新增或未知订单类型尝试获取Label,请处理如何保存 label_weight", 'warn');
            Helper::writeLog('get-label', '发现新增或未知订单尝试获取label' . json_encode($this->order));
            // @codingStandardsIgnoreEnd
        }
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
