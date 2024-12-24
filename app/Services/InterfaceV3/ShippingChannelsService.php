<?php

namespace App\Services\InterfaceV3;

use App\Commodity;
use App\CommodityWarehouse;
use App\Exceptions\LogicException;
use App\Helper;
use App\Http\Controllers\Api\V2\ApiController;
use App\Models\WarehouseShippingChannel;
use App\ShippingChannel;
use App\Warehouse;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;

class ShippingChannelsService
{
    /**
     * User: Yan
     * DateTime: 2024/12/6
     * @param string $shippingChannelKey
     * @param string $warehouseId
     * @return array
     * 获取渠道列表
     */
    public function channelsList(string $shippingChannelKey, string $warehouseId): array
    {
        $userId = !Auth::user() ?: Auth::user()->id;
        $channels = ShippingChannel::all($userId, $warehouseId)
            ->filter(function (ShippingChannel $channel) {
                return $channel->getAttribute('disabled') != 'true';
            });
        // 拿取仓库绑定渠道
        $channelKeys = WarehouseShippingChannel::getWarehouseBindChannelList($warehouseId);
        // 在这里筛选仓库绑定渠道
        foreach ($channels as $k => $channel) {
            $channelKey = $channel->toArray()['key'];
            if (!in_array($channelKey, $channelKeys)) {
                unset($channels[$k]);
            }
        }
        if ($shippingChannelKey) {
            $channels = $channels->filter(function (ShippingChannel $channel) use ($shippingChannelKey) {
                return stristr($channel->getAttribute('key'), $shippingChannelKey) ||
                    stristr($channel->getAttribute('chinese_name'), $shippingChannelKey) ||
                    stristr($channel->getAttribute('name'), $shippingChannelKey);
            })->values();
        }
        return $channels->map(function (ShippingChannel $item) {
            return [
                'channelName' => $item->getAttribute('key'),
                'name' => $item->getAttribute('name')
            ];
        })->values()->toArray();
    }

    /**
     * User: Yan
     * DateTime: 2024/12/7
     * @param $countryCode //国家代码
     * @param $postalCode //邮编
     * @param $weight //重量
     * @param $length //长度
     * @param $height //高度
     * @param $width //宽度
     * @param $state //州
     * @param $warehouseId //仓库ID
     * @return array
     * @throws LogicException
     * 运输费用计算
     */
    public function shippingChargeCalculate(
        $countryCode,
        $postalCode,
        $weight,
        $length,
        $height,
        $width,
        $state,
        $warehouseId
    ): array {
        $countries = config('countries');
        if (!isset($countries[$countryCode])) {# 判断是否是有效的国家代码
            throw new LogicException(__("exceptions.country-code-error"));
        }
        /** @var Warehouse $warehouse */
        $warehouse = Warehouse::query()->find($warehouseId);
        $warehouseCountry = $warehouse->country;

        list($length, $width, $height) = Helper::fixAllDimensions($length, $width, $height, 'shipping-charge-calc');
        $channels = ShippingChannel::all(
            Auth::user()->id,
            $warehouseId
        )->filter(function (ShippingChannel $channel) {
            return $channel->getAttribute('disabled') != 'true' && $channel->getAttribute('key') !== 'PAC_SS';
        });

        # 根据当前仓库拿取对应仓库绑定的渠道
        $channelKeys = [];
        if ($warehouseId) {
            $channelKeys = WarehouseShippingChannel::getWarehouseBindChannelList($warehouseId);
        }

        foreach ($channels as $key => $channel) {
            $config = $channel->toArray();
            if ($warehouseId && !in_array($config['key'], $channelKeys)) {
                unset($channels[$key]);
            }
        }

        // 这里判断是否拿取国际物流方式进行变动，
        // 老版判断逻辑是如果美国之外，全部认定为走国际物流
        // 新版的判断逻辑是如果当前选择的国家，和仓库国家不一致，则认定为国际物流
        // 美国之外 发国际物流
        if ($countryCode != $warehouseCountry) {
            // 此为国际物流
            $channels = $channels->filter(function (ShippingChannel $channel) {
                return $channel->getAttribute('international_channel', false);
            });
        } else {
            // 此为国内物流
            $channels = $channels->filter(function (ShippingChannel $channel) {
                return $channel->getAttribute('domestic_channel', false)
                ||
                !$channel->getAttribute('international_channel', false);
            });
        }

        $res = [];

        foreach ($channels as $channel) {
            $price = null;
            $channelName = $channel->getAttribute('key');

            $weight = $channel->getMaxInWeightAndVolumeWeight($weight, $length, $width, $height);
            $errors = $channel->available($weight, $length, $width, $height);
            if (count($errors) > 0) {
                $res[] = [
                    'name' => $channelName,
                    'ename' => $channel->getAttribute('name'),
                    'price' => $price,
                    'errors' => $errors
                ];
                continue;
            }

            $adapter = new EmptyOrderAdapter(
                $weight,
                $width,
                $height,
                $length,
                $postalCode,
                $countryCode,
                $state,
                $channel,
                $warehouseId
            );

            try {
                $price = $channel->getShippingPrice($adapter);
                $errors = [];
            } catch (LogicException $e) {
                $price = null;
                $errors = [$e->getMessage()];
            }

            $serviceChargeRate = $channel->getAttribute('service_charge_rate', 0);

            if ($serviceChargeRate && $price) {
                $price += round($price * $serviceChargeRate, 2);
            }


            $res[] = [
                'name' => $channelName,
                'eName' => $channel->getAttribute('name'),
                'price' => $price,
                'errors' => $errors
            ];
        }
        return $res;
    }
}
