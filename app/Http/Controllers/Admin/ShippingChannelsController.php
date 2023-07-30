<?php

namespace App\Http\Controllers\Admin;

use App\Helper;
use App\Models\WarehouseBindChannel;
use App\Setting;
use App\ShippingChannel;
use Illuminate\Http\Request;
use App\Http\Controllers\Controller;

class ShippingChannelsController extends Controller
{
    public function index(Request $request)
    {
        $channels = [];
        $channelKeys = [];

        $warehouseId = $request->input('warehouse_id');
        $queryWarehouseIds = explode(',', $warehouseId);

        if (count($queryWarehouseIds) > 1) {
            // 传入多个仓库，返回多个仓库的交集渠道
            foreach ($queryWarehouseIds as $id) {
                $tempChannelKeys = WarehouseBindChannel::getWarehouseBindChannelList($id);
                if (count($channelKeys) == 0) {
                    $channelKeys = $tempChannelKeys;
                    continue;
                }
                $channelKeys = array_intersect($channelKeys, $tempChannelKeys);
            }
        } else {
            if ($warehouseId) {
                $channelKeys = WarehouseBindChannel::getWarehouseBindChannelList($warehouseId);
            }
        }

        $channelsConfig = config('shipping.channels');
        foreach ($channelsConfig as $key => $config) {
            if ($warehouseId && !in_array($key, $channelKeys)) {
                continue;
            }
            $config['id'] = $key;
            $channels[] = (object)$config;
        }

        return $this->response($channels);
    }

    // 不走权限的渠道列表页
    public function all(Request $request)
    {
        return $this->index($request);
    }

    public function edit($key)
    {
        $channel_file = ShippingChannel::get($key)->toArray(); #文件里的配置
        $db_config = Setting::get(Setting::SHPPING_CHANNEL_CONFIG_PREFIX . $key); #数据库里的配置
        $db_config = $db_config ?: [];
        $channel_current = collect($channel_file)->replaceRecursive($db_config)->toArray();
        unset($channel_current['api_params']['extra_price_func']);
        return $this->response(compact('channel_file', 'channel_current', 'key'));
    }

    public function update($key, Request $request)
    {
        $data = $request->all();
        $prefix = "shipping-channel-config-";
        Setting::set($prefix . $key, $data);
        return $this->response();
    }
}
