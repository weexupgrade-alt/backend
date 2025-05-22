<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\LogicException;
use App\Helper;
use App\Http\Requests\Admin\WarehouseBindChannel\IndexRequest;
use App\Http\Requests\Admin\WarehouseBindChannel\SaveRequest;
use App\Models\WarehouseShippingChannel;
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
        $bindChannel = WarehouseShippingChannel::getWarehouseBindChannelList($warehouseId);
        // 拿取一下所有的渠道，已绑定渠道拿取一下交集
        $bindChannel = collect($bindChannel)
            ->intersect(
                collect(config('shipping.channels'))->keys()
            )
            ->values()
            ->toArray();

        // 拿取所有渠道文件
        $channelsConfigFile = config('shipping.channels_config_file');
        // 初始化出来 支持的渠道，和不支持的渠道
        $channels = [
            'support' => [],
            'not_support' => [],
        ];

        foreach ($channelsConfigFile as $name => $config) {
            /**
             * 这里要找出来当前仓库支持的渠道
             * 切割一下渠道名称，拿取渠道国家代码
             */
            list($channelCountry, $_) = explode('_', $name);
            // 拿取渠道配置文件
            $configContent = config('shipping.' . $config);
            $channelsName = array_keys($configContent);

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
        $configChannel = config('shipping.channels');
        $allChannels = array_keys($configChannel);
        foreach ($channels as $channel) {
            if (!in_array($channel, $allChannels)) {
                throw new LogicException(Helper::trans('warehouse-bind-channel.save.channel-not-exist', ['channel' => $channel]));
            }
        }

        DB::transaction(function () use ($warehouseId, $channels) {
            // 开始准备进行数据修改，启用选中渠道
            foreach ($channels as $channelName) {
                /** @var WarehouseShippingChannel $model */
                $model = WarehouseShippingChannel::firstOrCreate([
                    'warehouse_id' => $warehouseId,
                    'channel_key' => $channelName,
                ]);
                $model->status = WarehouseShippingChannel::STATUS_ACTIVE;
                $model->save();
            }

            // 禁止选中之外的渠道
            WarehouseShippingChannel::query()
                ->where('warehouse_id', $warehouseId)
                ->whereNotIn('channel_key', $channels)
                // 由于 使用update 不能够写入审计表，所以此处挨着修改状态，可预见的数据量并不大
                ->each(function ($item) {
                    $item->status = WarehouseShippingChannel::STATUS_INACTIVE;
                    $item->save();
                });
        });

        return $this->response(Helper::trans('warehouse-bind-channel.save.update-success'));
    }
}
