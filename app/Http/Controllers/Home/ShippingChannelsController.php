<?php

namespace App\Http\Controllers\Home;

use App\Http\Requests\Home\ShippingChannelsController\AllRequest;
use App\Models\WarehouseShippingChannel;
use App\Warehouse;
use DB;
use Auth;
use App\Commodity;
use App\DirectOrder;
use App\ShippingChannel;
use App\ShippingOrder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use stdClass;

class ShippingChannelsController extends BaseController
{
    public function all(AllRequest $request)
    {
        $warehouseId = $request->inputValueEmptyDefault('warehouseId', Commodity::currentWarehouse());
        $shippingMark = $request->input('shipping_mark', false);

        $channels = [];
        $all = ShippingChannel::all(
            Auth::user()->id,
            $warehouseId
        );

        // 过滤已禁用渠道
        $all = $this->filterCanUseChannels(\collect($all), $warehouseId);

        // 根据当前仓库拿取对应仓库绑定的渠道
        $channelKeys = [];
        if ($warehouseId) {
            $channelKeys = WarehouseShippingChannel::getWarehouseBindChannelList($warehouseId);
        }

        // 如果是上传箱唛场景，那么返回箱唛支持的渠道
        $shippingMarkConfig = [];
        if ($shippingMark) {
            $shippingMarkConfig = config('shipping.shipping_mark_channel');
        }

        foreach ($all as $key => $channel) {
            $config = $channel->toArray();
            if ($warehouseId && !in_array($config['key'], $channelKeys)) {
                continue;
            }

            if (count($shippingMarkConfig) > 0 && !in_array($config['key'], $shippingMarkConfig)) {
                continue;
            }

            $config['id'] = $key;
            $channels[] = (object) $config;
        }

        return $this->response($channels);
    }

    public function index(Request $request)
    {
        $queryData = $request->json('items');
        $country = $request->json('country');
        $orderType = $request->json('orderType');
        $warehouseId = $request->json('warehouseId', Commodity::currentWarehouse());
        /** @var Warehouse $warehouse */
        $warehouse = Warehouse::query()->find($warehouseId);
        $warehouseCountry = $warehouse->country;

        if ($orderType == "direct_order") {
            $channels = ShippingChannel::channelsByKeys(
                DirectOrder::channelKeys(),
                Auth::user()->id,
                $warehouseId
            );
            $channels = $this->filterCanUseChannels($channels, $warehouseId)->map(function ($channel) {
                $obj = $channel->toArray();
                $obj['errors'] = [];
                return $obj;
            });
            return $this->response($channels);
        }

        //获取商品ID where in 查询 避免N+1
        $commodityIds = array_map(function ($queryItem) {
            return $queryItem['id'];
        }, $queryData);

        $commodities = Commodity::whereIn('id', $commodityIds)->get();

        $commoditiesByKey = [];

        foreach ($commodities as $commodity) {
            $commoditiesByKey[(string) $commodity->id] = $commodity;
        }

        $items = [];

        //构建计算尺寸所用items结构
        foreach ($queryData as $queryDataItem) {
            $items[] = (object) [
                'commodity' => $commoditiesByKey[$queryDataItem['id']],
                'count' => $queryDataItem['count']
            ];
        }

        $items = collect($items);

        $weight = ShippingOrder::itemsSumWeight($items);

        $stdClass = new stdClass();
        $stdClass->items = $items;
        $dimensions = ShippingOrder::getDimensions($stdClass);

        $length = $dimensions['length'];
        $width  = $dimensions['width'];
        $height = $dimensions['height'];

        $channels = ShippingChannel::all(
            Auth::user()->id,
            $warehouseId
        );

        // 拿取仓库绑定渠道
        $channelKeys = WarehouseShippingChannel::getWarehouseBindChannelList($warehouseId);

        // 在这里筛选仓库绑定渠道
        foreach ($channels as $k => $channel) {
            $channelKey = $channel->toArray()['key'];
            if (!in_array($channelKey, $channelKeys)) {
                unset($channels[$k]);
            }
        }

        //筛选退件渠道
        if ($request->json('isReturnForm', false)) {
            $channels = $channels->filter(function (ShippingChannel $channel) {
                $return = $channel->getAttribute('return_channel', false);

                if ($return != false && is_array($return)) {
                    $return = in_array(\Auth::user()->default_warehouse, $return);
                }

                return $return;
            });
        } else {
            $channels = $channels->filter(function (ShippingChannel $channel) {
                return $channel->getAttribute('outbound_channel', false) || !$channel->getAttribute('return_channel', false);
            });
        }

        // 这里判断是否拿取国际物流方式进行变动，
        // 老版判断逻辑是如果美国之外，全部认定为走国际物流
        // 新版的判断逻辑是如果当前选择的国家，和仓库国家不一致，则认定为国际物流
        //美国之外 发国际物流
        if ($country != $warehouseCountry) {
            // 此为国际物流
            $channels = $channels->filter(function (ShippingChannel $channel) {
                return $channel->getAttribute('international_channel', false);
            });
        } else {
            // 此为国内物流
            $channels = $channels->filter(function (ShippingChannel $channel) {
                return $channel->getAttribute('domestic_channel', false) || !$channel->getAttribute('international_channel', false);
            });
        }
//        if ($country != 'US' && $country != 'CA') {
//            $channels = $channels->filter(function (ShippingChannel $channel) {
//                return $channel->getAttribute('international_channel', false);
//            });
//        } else {
//            $channels = $channels->filter(function (ShippingChannel $channel) {
//                return $channel->getAttribute('domestic_channel', false) || !$channel->getAttribute('international_channel', false);
//            });
//        }

        $channels = $this->filterCanUseChannels($channels, $warehouseId);

        $tips = config('shipping.tips');
        $channels = $channels->map(function (ShippingChannel $channel) use ($weight, $length, $width, $height, $tips) {
            $weight = $channel->getMaxInWeightAndVolumeWeight($weight, $length, $width, $height);

            $errors = $channel->available($weight, $length, $width, $height);

            $channelObject = $channel->toArray();

            $channelObject['tip'] = isset($tips[$channelObject['name']]) ? $tips[$channelObject['name']] : '';
            $channelObject['errors'] = $errors;
            return $channelObject;
        });

        return $this->response($channels);
    }

    private function filterCanUseChannels($channels, $warehouseId)
    {
        $channels = $channels->filter(function (ShippingChannel $channel) use ($warehouseId) {
            return $channel->getAttribute('disabled') != 'true';
        });

        return $channels;
    }
}
