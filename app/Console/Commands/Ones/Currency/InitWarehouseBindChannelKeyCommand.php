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
        $bindModel = new WarehouseBindChannel();
        // 拿取所有仓库
        $warehouses = Warehouse::query()->get();
        /** @var Warehouse $warehouse */
        foreach ($warehouses as $warehouse) {
            foreach ($channelLists as $channelList) {
                $channel_key = $channelList->toArray()['key'];
                $bindModelClone = clone $bindModel;

                if ($warehouse->currency == Warehouse::CURRENCY_CAD) {
                    if ($channel_key == 'POST_CAD' || $channel_key == 'UPS_CAD_GRD') {
                        $bindModelClone->channel_key = $channel_key;
                        $bindModelClone->warehouse_id = $warehouse->id;
                        $bindModelClone->save();
                    }
                }

                if ($warehouse->currency == Warehouse::CURRENCY_USD) {
                    if ($channel_key != 'POST_CAD' && $channel_key != 'UPS_CAD_GRD') {
                        $bindModelClone->channel_key = $channel_key;
                        $bindModelClone->warehouse_id = $warehouse->id;
                        $bindModelClone->save();
                    }
                }
            }
        }
    }
}
