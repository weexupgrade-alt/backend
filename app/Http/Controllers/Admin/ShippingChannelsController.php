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
use App\ShippingChannel;
use App\Warehouse;
use Illuminate\Http\JsonResponse;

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
        $channel_file = ShippingChannel::get($key)->toArray();
        $channel_file['common_parameters'] = collect(ShippingChannel::COMMON_PARAMETERS)->filter(fn ($item) => $item != 'enabled_parameters')->toArray();
        $channel_file['common_parameters'] = array_values($channel_file['common_parameters']);
        return $this->response([
            'channel_file' => $channel_file,
            'channel_current' => $channel_file,
            'key' => $key
        ]);
    }

    /**
     * @throws LogicException
     */
    public function update($key, UpdateRequest $request): JsonResponse
    {
        // 仅排除请求中的 common_parameters 字段
        $payload = $request->except(['common_parameters']);

        // 获取可编辑字段
        $canEditPayload = Helper::getEditPayload($payload, 'main');

        // 更新 channels_config 表
        foreach ($canEditPayload as $channelKey => $channelValue) {
            ChannelsConfig::set($key, $channelKey, $channelValue);
        }

        return $this->response();
    }

    /**
     * 获取渠道的元数据
     *
     * @return JsonResponse
     */
    public function metadata(): JsonResponse
    {
        $channelMetadata = config('shipping.channel_meta_data', []);
        // 去除一些属性
        unset($channelMetadata['enabled_parameters']);

        $language = app()->getLocale();
        $describeKey = $language === 'en_US' ? 'describe_english' : 'describe_chinese';
        $referKey = $language === 'en_US' ? 'refer_english' : 'refer_chinese';

        foreach ($channelMetadata as &$channelMetadatum) {
            $channelMetadatum['describe'] = $channelMetadatum[$describeKey];
            $channelMetadatum['refer'] = $channelMetadatum[$referKey];
        }

        return $this->response($channelMetadata);
    }
}
