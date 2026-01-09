<?php

namespace App\Services\Internal\Logistics;

use App\DimensionWithUnit;
use App\ShippingChannel;
use App\WeightConverter;
use Carbon\Carbon;

class Ups extends LogisticsService
{
    public const CHANNEL_NAME = 'ups';
    public const ACCOUNT_ID = [1 => '14XF86', 2 => '585F52', 3 => '81X127', 7 => 'EF4939', 8 => '14XF86', 11 => '04W674'];

    protected $billThirdParty = false;
    protected $billThirdPartyAccount = null;
    protected $billThirdPartyPostalCode = null;

    public function setBillThirdPartyInApi($key = null)
    {
        $custom = $this->order->getBillThirdParty();

        if (is_array($custom) && count($custom) == 2) {
            $this->billThirdPartyAccount = $custom['bill_third_party_account'];
            $this->billThirdPartyPostalCode = $custom['bill_third_party_postal_code'];
        } else {
            if (strtolower($key) == 'vc') {
                $this->billThirdPartyAccount = 'Y77524';
                $this->billThirdPartyPostalCode = '98109';
            } else {
                $this->billThirdPartyAccount = '14XF86';
                $this->billThirdPartyPostalCode = '60632';
            }
        }

        $this->billThirdParty = true;
    }

    public function getMeta()
    {
        $orderId = $this->order->getOrderId();
        $warehouseId = $this->order->getWarehouseId();

        $meta = [
            'default' => [
                "timestamp" => Carbon::now(),
                "warehouse_id" => $warehouseId,
                "orderId" => $orderId,
                "orderNumber" => $orderId,
                "hasBillThirdParty" => $this->billThirdParty,
                "billThirdParty" => [
                    "accountNumber" => $this->billThirdPartyAccount,
                    "postalCode" => $this->billThirdPartyPostalCode,
                ],
                "serviceCode" => $this->params['Service']['Code'],
                "shipperNumber" => static::ACCOUNT_ID[$warehouseId],
                "costCenter" => 1234, // 随意4位数字
            ],
            'shipFrom' => [],
            'shipTo' => [],
            'package' => [
                "service" => $this->getPackageService(),
            ],
        ];

        if ($this->order->getOrderType() == \App\ReturnOrder::class) {
            $meta['default']['labelType'] = $this->params['Service']['ReturnLabelType'];
        }

        $meta['package'] = array_merge(
            $meta['package'],
            $this->getReferences()
        );

        return $meta;
    }

    private function getPackageService()
    {
        $services = ShippingChannel::services();
        $meta = $this->order->getShippingChannelMeta();

        if (!isset($meta['service']) || !in_array($meta['service'], $services)) {
            return ShippingChannel::SERVICE_DELCON;
        }

        return $meta['service'];
    }

    protected function getShipFrom()
    {
        $shipFrom = $this->order->shipFromAddress();

        $address = parent::getShipFrom();

        $address['phone'] = $shipFrom->phone;

        return $address;
    }

    protected function getShipTo()
    {
        $shipTo = $this->order->shipToAddress();

        $address = parent::getShipTo();
        $address['phone'] = $shipTo->phone;
        $address['name'] = $shipTo->contact_name ?: $shipTo->company_name;
        $address['attentionName'] = isset($shipTo->order) ? $shipTo->order->warehouse_code : '';

        return $address;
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

        //note: ups 需要调用vendor服务，单位需要为英制： lb / in
        $length = (string)DimensionWithUnit::dimensionInUnit($this->order->length, 'in');
        $width = (string)DimensionWithUnit::dimensionInUnit($this->order->width, 'in');
        $height = (string)DimensionWithUnit::dimensionInUnit($this->order->height, 'in');

        return [
            "length" => $length,
            "width" => $width,
            "height" => $height,
            "units" => "in"
        ];
    }

    protected function getPackageWeight(bool $saveOrder = true)
    {
        $labelWeight = $this->order->weight * self::LABEL_WEIGHT_COEFFICIENT;
        //三方直连的订单 0.9那个系数变成1 也就是没系数 所有渠道都生效
        /** @psalm-suppress NoInterfaceProperties */
        if ($this->order->order_type == \App\OutboundOrder::TYPE_BILL_TO_THIRD) { /** @phpstan-ignore-line */
            $labelWeight = $this->order->weight; /** @phpstan-ignore-line */
        }
        $weight = $this->getWeightConverter($labelWeight, 'g')->getWeightInUnit($this->getPackageWeightUnits());
        // @wangdeer 校验 label 一致性时，不保存订单「因为获取 label 时已经保存过了，如果再保存会导致 updating 事件循环调用，造成死循环」
        if ($saveOrder) {
            $this->saveLabelWeight($labelWeight);
        }
        return [
            "units" => $this->getPackageWeightUnits(),
            "value" => $weight,
        ];
    }

    protected function getPackageWeightUnits()
    {
        return 'lb';
    }

    protected function getPackageId(bool $saveOrder = true)
    {
        return $this->order->orderId;
    }

    /**
     * 计算渠道额外的价格
     * @param array $params
     * @param bool $withOverResults
     * @return mixed
     * @throws LogicException
     */
    public function extraPrice($params, $withOverResults = false)
    {
        $actualWeight = !empty($this->order->actual_weight) ? $this->order->actual_weight : $this->order->itemsWeight();

        $length = $this->order->length;
        $width = $this->order->width;
        $height = $this->order->height;
        // 用于计算渠道额外的价格时需要使用到的额外条件
        $extraParams = [
            'totalVolume' => $this->order->total_volume,
        ];

        if (!isset($params['extra_price_func'])) {
            return parent::extraPrice($params, $withOverResults);
        }

        return call_user_func_array($params['extra_price_func'], [
            $actualWeight,
            $length,
            $width,
            $height,
            $extraParams,
            $withOverResults,
            $this->order->user_id
        ]);
    }

    // 1号仓不需要支付到三方
    public static function supportThirdPartyWarehouses()
    {
        return collect(array_keys(static::ACCOUNT_ID))->filter(function ($k) {
            return $k != 1;
        })->values()->all();
    }
}
