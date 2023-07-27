<?php

namespace App\Services\Logistics;

use App\WeightConverter;
use App\Helper;
use App\ShippingChannel;
use Cache;
use Carbon\Carbon;
use App\DimensionWithUnit;

class FedEx extends LogisticsService
{
    public const CHANNEL_NAME = 'fedex';

    protected $billThirdParty = false;
    protected $billThirdPartyAccount = null;
    protected $billThirdPartyPostalCode = null;

    public function setBillThirdPartyInApi($key = null)
    {
        $custom = $this->order->getBillThirdParty();

        if (is_array($custom) && count($custom) == 2) {
            $this->billThirdPartyAccount = $custom['bill_third_party_account'];
            $this->billThirdPartyPostalCode = $custom['bill_third_party_postal_code'];
            $this->billThirdParty = true;
        }
    }

    public function getMeta()
    {
        $meta = [
            'default' => [
                "ShipTimestamp" => Carbon::now(),
                "ServiceType" => "FEDEX_GROUND",
                "warehouse_id" => $this->order->getWarehouseId(),
                "hasBillThirdParty" => $this->billThirdParty,
                "billThirdParty" => [
                    "accountNumber" => $this->billThirdPartyAccount,
                    "postalCode" => $this->billThirdPartyPostalCode,
                ],
                "orderId" => $this->order->getOrderId(),
            ],
            'shipFrom' => [],
            'shipTo' => [],
            'package' => [
                "service" => $this->getPackageService()
            ],
        ];

        $meta['package'] = array_merge(
            $meta['package'],
            $this->getReferences()
        );

        return $meta;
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

        return $address;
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

        // 小包的尺寸长宽高都为字符串，默认以厘米为单位转为in
        // 大宗的尺寸长宽高都为DimensionConverter对象，直接转为in
        $length = (string)DimensionWithUnit::dimensionInUnit($this->order->length, 'cm');
        $width = (string)DimensionWithUnit::dimensionInUnit($this->order->width, 'cm');
        $height = (string)DimensionWithUnit::dimensionInUnit($this->order->height, 'cm');

        return [
            "length" => $length,
            "width" => $width,
            "height" => $height,
            "units" => "cm"
        ];
    }

    protected function getPackageWeight()
    {
        $weight = (new WeightConverter($this->order->weight, 'g'))->getWeightInUnit($this->getPackageWeightUnits());

        return [
            "units" => $this->getPackageWeightUnits(),
            "value" => $weight,
        ];
    }

    protected function getPackageWeightUnits()
    {
        return 'kg';
    }

    protected function getPackageId()
    {
        return $this->order->orderId;
    }

    /**
     * 计算渠道额外的价格
     * @param bool $withOverResults
     * @return mixed
     * @throws \App\Exceptions\LogicException
     */
    public function extraPrice($params, $withOverResults = false)
    {
        $actualWeight = !empty($this->order->actual_weight) ? $this->order->actual_weight : $this->order->itemsWeight();
        $weight = (new WeightConverter($actualWeight, 'g'))->getWeightInUnit('lb');

        $length = DimensionWithUnit::dimensionInUnit($this->order->length, 'cm');
        $width = DimensionWithUnit::dimensionInUnit($this->order->width, 'cm');
        $height = DimensionWithUnit::dimensionInUnit($this->order->height, 'cm');

        if (!isset($params['extra_price_func'])) {
            return parent::extraPrice($params, $withOverResults);
        }

        return call_user_func_array($params['extra_price_func'], [
            $weight,
            $length,
            $width,
            $height,
            $withOverResults,
            $this->order->user_id
        ]);
    }
}
