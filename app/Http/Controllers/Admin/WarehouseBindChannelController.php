<?php

namespace App\Http\Controllers\Admin;

use App\ChannelsConfig;
use App\Exceptions\LogicException;
use App\Helper;
use App\Http\Requests\Admin\WarehouseBindChannel\IndexRequest;
use App\Http\Requests\Admin\WarehouseBindChannel\SaveRequest;
use App\Models\WarehouseShippingChannel;
use App\ShippingChannel;
use App\Warehouse;
use Illuminate\Support\Facades\DB;

class WarehouseBindChannelController extends BaseController
{
    public function index(IndexRequest $request)
    {
        // 获取当前仓库绑定的渠道
        $warehouseId = $request->input('warehouse_id');
        $warehouse = Warehouse::query()->find($warehouseId);
        if (is_null($warehouse)) {
            throw new LogicException(Helper::trans('warehouse-bind-channel.index.warehouse-not-exist'));
        }
        // 将国家代码大写
        /**
         * @psalm-suppress UndefinedMagicPropertyFetch
         */
        $warehouseCountry = strtoupper($warehouse->country);
        // 拿取现在已经绑定的渠道
        $bindChannelList = WarehouseShippingChannel::query()
            ->where('warehouse_id', $warehouseId)
            ->where('status', WarehouseShippingChannel::STATUS_ACTIVE)
            ->get(['channel_key', 'is_support_outbound_create', 'is_support_return_create', 'supported_outbound_types'])
            ->toArray();

        $allChannelKeys = ChannelsConfig::query()->pluck('key')->toArray();

        // 过滤有效渠道并格式化
        $bindChannel = [];
        foreach ($bindChannelList as $item) {
            if (in_array($item['channel_key'], $allChannelKeys)) {
                $bindChannel[] = [
                    'key' => $item['channel_key'],
                    'is_support_outbound_create' => (bool)$item['is_support_outbound_create'],
                    'is_support_return_create' => (bool)$item['is_support_return_create'],
                    'supported_outbound_types' => $item['supported_outbound_types'],
                ];
            }
        }

        // 获取所有渠道
        $channelList = ShippingChannel::all();
        // 获取所有渠道分类
        $channelListClass = collect($channelList)
            ->groupBy('class')
            ->map(function ($item) {
                return $item->pluck('key');
            })
            ->toArray();
        // 初始化出来 支持的渠道，和不支持的渠道
        $channels = [
            'support' => [],
            'not_support' => [],
        ];

        foreach ($channelListClass as $name => $channelsName) {
            /**
             * 这里要找出来当前仓库支持的渠道
             * 切割一下渠道名称，拿取渠道国家代码
             */
            list($channelCountry, $_) = explode('_', $name);
            // 拿取渠道配置文件
            if ($channelCountry === 'USER') {
                $channels['support'][$name] = $channelsName;
                continue;
            }

            if ($channelCountry === $warehouseCountry) {
                $channels['support'][$name] = $channelsName;
            } else {
                $channels['not_support'][$name] = $channelsName;
            }
        }

        return $this->response(['bind_channel' => $bindChannel, 'all_channel' => $channels]);
    }

    public function save(SaveRequest $request)
    {
        $warehouseId = $request->input('warehouse_id');
        $channels = $request->input('channels');

        $warehouse = Warehouse::query()->find($warehouseId);
        if (is_null($warehouse)) {
            throw new LogicException(Helper::trans('warehouse-bind-channel.save.warehouse-not-exist'));
        }
        // 验证下 提交过来的渠道是否是合法渠道
        $allChannels = ChannelsConfig::query()->pluck('key')->toArray();
        $submittedChannelKeys = array_column($channels, 'key');

        foreach ($submittedChannelKeys as $channelKey) {
            if (!in_array($channelKey, $allChannels)) {
                throw new LogicException(Helper::trans('warehouse-bind-channel.save.channel-not-exist', ['channel' => $channelKey]));
            }
        }

        DB::transaction(function () use ($warehouseId, $channels, $submittedChannelKeys) {
            // 开始准备进行数据修改，启用选中渠道并更新配置
            foreach ($channels as $channelData) {
                /** @var WarehouseShippingChannel $model */
                $model = WarehouseShippingChannel::firstOrCreate([
                    'warehouse_id' => $warehouseId,
                    'channel_key' => $channelData['key'],
                ]);
                $model->status = WarehouseShippingChannel::STATUS_ACTIVE;
                $model->is_support_outbound_create = $channelData['is_support_outbound_create'];
                $model->is_support_return_create = $channelData['is_support_return_create'];
                $model->supported_outbound_types = $channelData['supported_outbound_types'] ?? null;
                $model->save();
            }

            // 禁止选中之外的渠道
            WarehouseShippingChannel::query()
                ->where('warehouse_id', $warehouseId)
                ->whereNotIn('channel_key', $submittedChannelKeys)
                // 由于 使用update 不能够写入审计表，所以此处挨着修改状态，可预见的数据量并不大
                ->each(function ($item) {
                    $item->status = WarehouseShippingChannel::STATUS_INACTIVE;
                    $item->save();
                });
        });

        return $this->response(Helper::trans('warehouse-bind-channel.save.update-success'));
    }
}
