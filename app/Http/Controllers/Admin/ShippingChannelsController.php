<?php

namespace App\Http\Controllers\Admin;

use App\Helper;
use App\Http\Requests\Admin\ShippingChannelsController\BatchQueryWarehouseChannelsRequest;
use App\Http\Requests\Admin\ShippingChannelsController\IndexRequest;
use App\Models\WarehouseShippingChannel;
use App\Setting;
use App\ShippingChannel;
use App\Warehouse;
use Illuminate\Http\Request;
use App\Http\Controllers\Controller;

class ShippingChannelsController extends Controller
{
    public function index(IndexRequest $request)
    {
        $warehouseId = $request->input('warehouse_id');
        $channels = [];

        $channelKeys = [];
        if ($warehouseId) {
            $channelKeys = WarehouseShippingChannel::getWarehouseBindChannelList($warehouseId);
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
    public function all(IndexRequest $request)
    {
        return $this->index($request);
    }

    /**
     * 批量传入仓库id，返回对应仓库绑定的渠道，如果没有传参，那么返回所有仓库
     * @param BatchQueryWarehouseChannelsRequest $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function batchQueryWarehouseChannels(BatchQueryWarehouseChannelsRequest $request)
    {
        $channels = [];
        $channelsConfig = config('shipping.channels');

        $warehouseId = $request->input('warehouse_id');
        // 如果没传入参数，那么拿取所有仓库id
        if ($warehouseId) {
            $queryWarehouseIds = explode(',', $warehouseId);
        } else {
            $queryWarehouseIds = Warehouse::pluck('id')->toArray();
        }

        foreach ($queryWarehouseIds as $warehouseId) {
            if (empty($warehouseId)) {
                continue;
            }

            $channelKeys = WarehouseShippingChannel::getWarehouseBindChannelList($warehouseId);
            foreach ($channelsConfig as $key => $config) {
                if (!in_array($key, $channelKeys)) {
                    continue;
                }
                $config['id'] = $key;
                $channels[$warehouseId][] = (object)$config;
            }
        }

        return $this->response($channels);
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
