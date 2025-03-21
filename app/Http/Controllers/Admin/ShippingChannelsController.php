<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ShippingChannelsController\BatchQueryWarehouseChannelsRequest;
use App\Http\Requests\Admin\ShippingChannelsController\IndexRequest;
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
        $channel_file['common_parameters'] = ShippingChannel::COMMON_PARAMETERS;
        $db_config = Setting::get(Setting::SHPPING_CHANNEL_CONFIG_PREFIX . $key); #数据库里的配置
        $db_config = $db_config ?: [];
        $channel_current = collect($channel_file)->replaceRecursive($db_config)->toArray();
        $channel_current['common_parameters'] = ShippingChannel::COMMON_PARAMETERS;
        unset($channel_current['api_params']['extra_price_func']);
        return $this->response(compact('channel_file', 'channel_current', 'key'));
    }

    public function update($key, Request $request)
    {
        $data = $request->except([
            // 排除通用参数字段
            'common_parameters'
        ]);

        // 只更新指定的字段「前端页面表单允许修改的字段」
        // $data = $request->only([
        //     'name',                 // 渠道名称
        //     'chinese_name',         // 渠道中文名称
        //     'english_name',         // 渠道英文名称
        //     'disabled',             // 禁用渠道
        //     'weight_limit',         // 重量限制
        //     'weight_limit_unit',    // 重量单位
        //     'length_limit',         // 长度限制
        //     'width_limit',          // 宽度限制
        //     'height_limit',         // 高度限制
        //     'dimension_equation',   // 尺寸方程
        //     'dimension_limit',      // 尺寸限制
        //     'dimension_limit_unit', // 尺寸单位
        //     'price',                // 价格
        //     'service_charge_rate',  // 服务费比例
        //     'fule_rate',            // 燃油费比例
        //     'vol_weight_parameter', // 体积重参数
        // ]);

        // $data = array_filter($data, function ($value) {
        //     return $value !== null && $value !== '';
        // });

        $prefix = "shipping-channel-config-";
        Setting::set($prefix . $key, $data);
        return $this->response();
    }
}
