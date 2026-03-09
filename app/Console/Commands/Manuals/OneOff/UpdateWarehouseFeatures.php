<?php

namespace App\Console\Commands\Manuals\OneOff;

use App\Models\WarehouseShippingChannel;
use App\ShippingOrder;
use App\Warehouse;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

// @codingStandardsIgnoreStart
class UpdateWarehouseFeatures extends Command
{
    protected $signature = 'one-off:update-warehouse-features';

    protected $description = '更新仓库物流渠道和仓库功能配置';

    public function handle()
    {
        $this->info('开始更新仓库物流渠道和功能配置...');

        DB::transaction(function () {
            $this->updateShippingChannels();
            $this->updateWarehouseFeatures();
        });

        $this->info('更新完成。');
        return 0;
    }

    private function updateShippingChannels()
    {
        $this->info('11: 更新仓库物流渠道 (UPS_GRD 不支持一件代发)...');

        $channels = WarehouseShippingChannel::where('channel_key', 'UPS_GRD')->get();
        $count = 0;

        foreach ($channels as $channel) {
            $types = $channel->supported_outbound_types;

            // 排除 outbound_order
            if (empty($types)) {
                $types = [
                    ShippingOrder::TYPE_CUSTOMER_LABEL,
                    ShippingOrder::TYPE_BILL_TO_THIRD,
                    ShippingOrder::TYPE_TRANSFER,
                ];
                $channel->supported_outbound_types = $types;
                $channel->save();
                $count++;
                continue;
            }

            // 检查是否存在 outbound_order 并将其移除
            if (in_array(ShippingOrder::TYPE_OUTBOUND_ORDER, $types)) {
                $types = array_values(array_filter($types, function ($type) {
                    return $type !== ShippingOrder::TYPE_OUTBOUND_ORDER;
                }));
                $channel->supported_outbound_types = $types;
                $channel->save();
                $count++;
            }
        }

        $this->info("更新了 {$count} 个仓库渠道配置");
    }

    private function updateWarehouseFeatures()
    {
        $this->info('2: 更新仓库功能配置...');

        $allowedWarehouses = ['ON1', 'CA1', 'IL1', 'TX1', 'CA3'];
        
        // 查找不在允许列表中的仓库
        $warehouses = Warehouse::whereNotIn('code', $allowedWarehouses)->get();
        $count = 0;

        foreach ($warehouses as $warehouse) {
            $config = $warehouse->feature_config ?? [];
            
            // 检查是否需要更新
            if (!isset($config['inbound_create']) || $config['inbound_create'] !== false) {
                $config['inbound_create'] = false;
                $warehouse->feature_config = $config;
                $warehouse->save();
                $count++;
            }
        }

        $this->info("更新了 {$count} 个仓库的功能配置");
    }
}
// @codingStandardsIgnoreEnd
