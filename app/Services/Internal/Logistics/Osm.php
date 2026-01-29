<?php

namespace App\Services\Internal\Logistics;

use App\DimensionWithUnit;
use App\Exceptions\LogicException;
use App\Helper;
use App\OutboundOrder;
use App\ShippingChannel;
use App\WeightConverter;

/**
 * @property OutboundOrder $order
 */
class Osm extends LogisticsService
{
    public const CHANNEL_NAME = 'osm';

    public function getMeta()
    {
        $warehouseId = 1;
        if ($this->order->getWarehouseId()) {
            $warehouseId = $this->order->getWarehouseId();
        }

        $account = config('services.osm');
        if (!isset($account[$warehouseId])) {
            throw new LogicException(Helper::trans('logistics.osm.get-meta.unsupport-warehouse', ['warehouse' => $warehouseId]));
        }
        $account = $account[$warehouseId];

        // 根据 https://github.com/zipto/vendor-service-api/issues/33 此issues 进行改到， OSM渠道 mailClass 都选择1
        $mailClass = 1;
        // 去掉渠道显性判断 ZIPTO_PS 5. 已废弃
        // 去掉渠道显性判断 ZIPTO_EXP_PLUS 7. 已废弃
        // 去掉渠道显性判断 ZIPTO_EXP_PLUS_SP 1. 已废弃
        //        if (in_array($this->order->shipping_channel_key, ['ZIPTO_EXP_PLUS', 'ZIPTO_EXP_PLUS_SP', 'ZIPTO_PS'])) {
        //            $mailClass = 1;
        //        } else {
        //            $mailClass = 2;
        //        }

        $meta =  [
            'default' => [
                "mid" => $account['mid'],
                "OSMDestination" => $account['osmdestination'],
                'costCenter' => $account['costcenter'],
                "serviceLevel" => 1,
                "mailClass" => $mailClass,
                "labelSize" => "4X6",
                "endorsement" => 0,
                "hazardous" => 0,
                "delcon" => 'Y',
                "orderId" => $this->order->getOrderId(),
            ],
            'shipFrom' => [
                'companyName' => 'ZIPTO',
            ],
            'shipTo' => [],
            'package' => $this->getReferences(),
        ];

        // 部分产品发osm渠道需要合规 https://github.com/zipto/backend-app/issues/3453
        // 去掉渠道显性判断 ZIPTO_EXP 9. 是否需要合规 是
        // 去掉渠道显性判断 ZIPTO_EXP_PLUS 8. 是否需要合规 是
        /** @var ShippingChannel $shippingChannel */
        $shippingChannel = $this->order->getShippingChannel();
        if ($shippingChannel && $shippingChannel->needCompliance()) { /** @phpstan-ignore-line */
            $hazardous = 0;
            $this->order->items()->each(function ($item) use (&$hazardous) {
                if ($item->commodity->category_id == 19) {
                    $hazardous = 1;
                    return false;
                }
            });
            if ($hazardous) {
                $meta['default']['hazardous'] = $hazardous;
                $meta['default']['hazardousExtraServiceCode'] = 816;
            }
        }
        return $meta;
    }

    protected function getPackageWeightUnits()
    {
        return 'lb';
    }

    /**
     * note：osm 当前并不会用到尺寸
     * 之所以有这个方法是因为osm 重量单位为 lb , 通常尺寸单位需要为 in ，这样才与 lb 一致
     * 所以这里覆写了父类的方法，设置尺寸单位为 in
     */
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
        if ($this->order->order_type == \App\OutboundOrder::TYPE_BILL_TO_THIRD) {
            $labelWeight = $this->order->weight;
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

    protected function getPackageId(bool $saveOrder = true)
    {
        return $this->order->getOrderId();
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

    protected function getPackageItems()
    {
        $items = [];
        foreach ($this->order->shipItems() as $item) {
            $items[] = [
                "sku" => $item->commodity->SKU,
                "itemDescription" => $item->commodity->declareEnglishName,
                "unitPrice" => $item->commodity->declareValue,
                "count" => intval($item->count),
                "unitWeight" => $this->getWeightConverter($item->commodity->weight, 'g')
                    ->getWeightInUnit($this->getPackageWeightUnits())
            ];
        }
        return $items;
    }
}
