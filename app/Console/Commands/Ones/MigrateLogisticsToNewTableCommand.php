<?php

namespace App\Console\Commands\Ones;

use App\Models\OrderLogistics;
use App\OutboundOrder;
use Illuminate\Console\Command;

class MigrateLogisticsToNewTableCommand extends Command
{
    protected $signature = 'ones:logistics-migrate-new-table';

    protected $description = '临时脚本，把订单表的物流信息，迁移到新的物流表中';

    public function handle()
    {
        $channelKeys = $this->getChannelKeys();
        OutboundOrder::whereNotNull('delivery_info')->chunkById(1000, function ($orders) use ($channelKeys) {
            foreach ($orders as $order) {
                $company = $channelKeys[$order->shipping_channel_key];
                OrderLogistics::create([
                    'orderable_id' => $order->id,
                    'orderable_type' => 'App\OutboundOrder',
                    'channel' => $company,
                    'channel_key' => $order->shipping_channel_key,
                    'status' => $order['delivery_info'],
                    'status_time' => $order['delivered_time'],
                ]);
            }
        });
    }

    private $companies = [
        'dhl',
        'fedex',
        'osm',
        'ups',
        'asendia',
        'usps',
        'exp'
    ];

    private function getChannelKeys()
    {
        $channel_keys = [];
        foreach ($this->companies as $company) {
            $config_file = "channel_" . $company;
            $shipping_config = config("shipping." . $config_file);
            foreach ($shipping_config as $channel => $tmp) {
                $channel_keys[$channel] = $company;
            }
        }
        return $channel_keys;
    }
}
