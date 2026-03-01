<?php

namespace App\Services\Internal\Logistics;

use App\ShippingChannel;
use App\WeightConverter;
use Carbon\Carbon;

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

        if ($this->order->getOrderType() == \App\ReturnOrder::class) {
            $meta['default']['labelType'] = $this->params['Service']['ReturnLabelType'];
        }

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

        $length = (string)$this->order->length;
        $width = (string)$this->order->width;
        $height = (string)$this->order->height;

        return [
            "length" => $length,
            "width" => $width,
            "height" => $height,
            "units" => "cm"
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
        return 'kg';
    }

    protected function getPackageId(bool $saveOrder = true)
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
        $weight = !empty($this->order->actual_weight) ? $this->order->actual_weight : $this->order->itemsWeight();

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
            $weight,
            $length,
            $width,
            $height,
            $extraParams,
            $withOverResults,
            $this->order->user_id
        ]);
    }
}
