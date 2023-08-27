<?php

namespace App\Console\Commands\Ones\Currency;

use App\Models\WarehouseBindChannel;
use App\ShippingChannel;
use App\Warehouse;
use App\WarehousesStorage;

class InitWarehouseBindChannelKeyCommand extends \Illuminate\Console\Command
{
    protected $signature = 'ones:init-warehouse-bind-channel-key-data';

    protected $description = '一次性脚本，多币种上线后初始化各个仓库和渠道的关联';

    public function handle(): void
    {
        // 拿取所有渠道
        $channelLists = ShippingChannel::all();
        // 拿取所有仓库
        $warehouses = Warehouse::query()->get();
        /** @var Warehouse $warehouse */
        foreach ($warehouses as $warehouse) {
            print_r('开始绑定仓库：' . $warehouse->id . PHP_EOL);
            foreach ($channelLists as $channelList) {
                $channel_key = $channelList->toArray()['key'];

                // 如果已经创建过 则跳过
                if (
                    WarehouseBindChannel::query()
                        ->where('channel_key', $channel_key)
                        ->where('warehouse_id', $warehouse->id)
                        ->first()
                ) {
                    continue;
                }

                if ($warehouse->currency == Warehouse::CURRENCY_CAD) {
                    if ($channel_key == 'POST_CAD' || $channel_key == 'UPS_CAD_GRD' || $channel_key == 'PAC_SS') {
                        $bindModel = new WarehouseBindChannel();
                        $bindModel->channel_key = $channel_key;
                        $bindModel->warehouse_id = $warehouse->id;
                        $bindModel->save();
                    }
                }

                if ($warehouse->currency == Warehouse::CURRENCY_USD) {
                    if ($channel_key != 'POST_CAD' && $channel_key != 'UPS_CAD_GRD') {
                        $bindModel = new WarehouseBindChannel();
                        $bindModel->channel_key = $channel_key;
                        $bindModel->warehouse_id = $warehouse->id;
                        $bindModel->save();
                    }
                }
            }
        }
    }
}
