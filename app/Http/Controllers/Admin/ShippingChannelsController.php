<?php

namespace App\Http\Controllers\Admin;

use App\ChannelsConfig;
use App\Exceptions\LogicException;
use App\Helper;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ShippingChannelsController\BatchQueryWarehouseChannelsRequest;
use App\Http\Requests\Admin\ShippingChannelsController\IndexRequest;
use App\Http\Requests\Admin\ShippingChannelsController\UpdateRequest;
use App\Models\WarehouseShippingChannel;
use App\Setting;
use App\ShippingChannel;
use App\Warehouse;
use Illuminate\Http\Request;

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

        $channelsConfig = ChannelsConfig::query()->get();
        $channelsConfig = collect($channelsConfig)->keyBy('key');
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
        $channelAll = ShippingChannel::all(null, null, false);

        $channels = [];
        foreach ($channelAll as $config) {
            $config = $config->toArray();
            $config['id'] = $config['key'];
            $channels[] = (object)$config;
        }

        return $this->response($channels);
    }

    /**
     * 批量传入仓库id，返回对应仓库绑定的渠道，如果没有传参，那么返回所有仓库
     * @param BatchQueryWarehouseChannelsRequest $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function batchQueryWarehouseChannels(BatchQueryWarehouseChannelsRequest $request)
    {
        $channels = [];
        $channelsConfig = ChannelsConfig::query()->get();
        $channelsConfig = collect($channelsConfig)->keyBy('key');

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
        $channel_file['common_parameters'] = ShippingChannel::COMMON_PARAMETERS;
        $db_config = Setting::get(Setting::SHPPING_CHANNEL_CONFIG_PREFIX . $key); #数据库里的配置
        $db_config = $db_config ?: [];
        $channel_current = collect($channel_file)->replaceRecursive($db_config)->toArray();
        $channel_current['common_parameters'] = ShippingChannel::COMMON_PARAMETERS;
        unset($channel_current['api_params']['extra_price_func']);
        return $this->response(compact('channel_file', 'channel_current', 'key'));
    }

    public function update($key, UpdateRequest $request)
    {
        $data = $request->except([
            // 排除通用参数字段
            'common_parameters'
        ]);
        // 通用参数是否全部提交
        // 判断 common_parameters 中的字段是否全部在 $data 中
        $dataKeys = array_keys($data);
        $commonDiff = array_diff(ShippingChannel::COMMON_PARAMETERS, $dataKeys);
        if (!empty($commonDiff)) {
            throw new LogicException(Helper::trans('shipping-channels.update.common-parameters-not-submitted', ['parameters' => implode(',', $commonDiff)]));
        }

        // 已启用参数是否全部提交
        $enableDiff = array_diff($data['enabled_parameters'], $dataKeys);
        if (!empty($enableDiff)) {
            throw new LogicException(Helper::trans('shipping-channels.update.enabled-parameters-not-submitted', ['parameters' => implode(',', $enableDiff)]));
        }

        $prefix = "shipping-channel-config-";
        Setting::set($prefix . $key, $data);
        // 更新 channels_config 表
        foreach ($data as $channelKey => $channelValue) {
            ChannelsConfig::set($key, $channelKey, $channelValue);
        }
        return $this->response();
    }
}
