<?php

namespace App\Http\Controllers\Home;

use DB;
use Auth;
use App\Commodity;
use App\DirectOrder;
use App\ShippingChannel;
use App\ShippingOrder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class ShippingChannelsController extends BaseController
{
    public function all(Request $request)
    {
        $warehouseId = $request->input('warehouseId', Commodity::currentWarehouse());

        $channels = [];
        $all = ShippingChannel::all(
            Auth::user()->id,
            $warehouseId
        );

        foreach ($all as $key => $channel) {
            $config = $channel->toArray();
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

        if ($orderType == "direct_order") {
            $channels = ShippingChannel::channelsByKeys(
                DirectOrder::channelKeys(),
                Auth::user()->id,
                $warehouseId
            );
            $channels = $this->filterCanUseChannels($channels, $orderType)->map(function ($channel) {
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
        $length = ShippingOrder::itemsSumLength($items);
        $width  = ShippingOrder::itemsSumWidth($items);
        $height = ShippingOrder::itemsSumHeight($items);

        $channels = ShippingChannel::all(
            Auth::user()->id,
            $warehouseId
        );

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

        //美国之外 发国际物流
        if ($country != 'US') {
            $channels = $channels->filter(function (ShippingChannel $channel) {
                return $channel->getAttribute('international_channel', false);
            });
        } else {
            $channels = $channels->filter(function (ShippingChannel $channel) {
                return $channel->getAttribute('domestic_channel', false) || !$channel->getAttribute('international_channel', false);
            });
        }

        $channels = $this->filterCanUseChannels($channels, $orderType);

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

    private function filterCanUseChannels($channels, $orderType)
    {
        $permissions = config("user_shipping." . $orderType);

        $channels = $channels->filter(function (ShippingChannel $channel) use ($orderType, $permissions) {
            return $channel->getAttribute('disabled') != 'true' && $channel->canUseChannel($orderType, \Auth::user()->id, $permissions);
        });

        return $channels;
    }
}
