<?php

namespace App\Services\InterfaceV3;

use App\Commodity;
use App\CommodityWarehouse;
use App\Exceptions\LogicException;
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
     * @param string $key
     * @param string $warehouseId
     * @return array
     * 获取渠道列表
     */
    public function channelsList(string $key, string $warehouseId): array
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
        if ($key) {
            $channels = $channels->filter(function (ShippingChannel $channel) use ($key) {
                return stristr($channel->getAttribute('key'), $key) ||
                    stristr($channel->getAttribute('chinese_name'), $key) ||
                    stristr($channel->getAttribute('name'), $key);
            })->values();
        }
        return $channels->map(function (ShippingChannel $item) {
            return [
                'key' => $item->getAttribute('key'),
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
        $channels = ShippingChannel::all(
            Auth::user()->id,
            $warehouseId
        )->filter(function (ShippingChannel $channel) {
            return $channel->getAttribute('disabled') != 'true';
        })->filter(function (ShippingChannel $channel) {
            return $channel->getAttribute('key') !== 'PAC_SS';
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
                    || !$channel->getAttribute('international_channel', false);
            });
        }

        $res = [];

        foreach ($channels as $k => $channel) {
            /* @var $channel ShippingChannel */
            $price       = null;
            $channelName = $channel->getAttribute('key');
            $weight      = $channel->getMaxInWeightAndVolumeWeight($weight, $length, $width, $height);
            $errors      = $channel->available($weight, $length, $width, $height);

            if (count($errors) > 0) {
                $res[] = [
                    'name' => $channelName,
                    'ename' => $channel->getAttribute('name'),
                    'price' => $price,
                    'errors' => '不适用'
                ];
                continue;
            }

            if ($channel->getAttribute('price')) {
                //if channel has price setting
                $price = $channel->getAttribute('price');
            } else {
                if ($countryCode != 'US') {
                    $zone = $countryCode;
                } else {
                    $zone = $this->getShippingZone($channel, $postalCode);
                }
                if (is_null($zone)) {
                    if ($channel->isSetPriceTable() && !$channel->isSetZoneTable()) {
                        $adapter = new EmptyOrderAdapter(
                            $weight,
                            $width,
                            $height,
                            $length,
                            $postalCode,
                            $countryCode,
                            $state,
                            $channel
                        );
                        $price = $channel->getShippingPrice($adapter);
                    }
                } else {
                    $adapter = new EmptyOrderAdapter(
                        $weight,
                        $width,
                        $height,
                        $length,
                        $postalCode,
                        $countryCode,
                        $state,
                        $channel
                    );
                    $price = $channel->getShippingPrice($adapter);
                }
            }

            $serviceChargeRate = $channel->getAttribute('service_charge_rate', 0);

            if ($serviceChargeRate) {
                $price += round($price * $serviceChargeRate, 2);
            }


            $res[] = [
                'name' => $channelName,
                'eName' => $channel->getAttribute('name'),
                'price' => $price,
                'errors' => ''
            ];
        }
        return $res;
    }

    /**
     * User: Yan
     * DateTime: 2024/12/7
     * @param ShippingChannel $channel
     * @param $postalCode
     * @return mixed|null
     * @throws LogicException
     * 根据邮编获取分区
     */
    protected function getShippingZone(ShippingChannel $channel, $postalCode): mixed
    {
        if ($channel->getAttribute('zone_table')) {
            if ($channel->isInternationalChannel()) {
                //国际渠道通过国家代码获取分区
                return null;
            } else {
                //国内渠道通过邮编获取分区
                return $channel->getZoneOfPostalCode($postalCode);
            }
        } else {
            return null;
        }
    }
}
