<?php

namespace App\Console\Commands\Ones;

use App\BulkOutboundOrder;
use App\BulkStorageHistory;
use App\BulkWarehouseEntry;
use App\BulkWarehousesPutCommodityBatch;
use App\ChargeDetail;
use App\ChargeSchedules;
use App\Models\TruckDeliveryOrder;
use App\Models\TruckInboundOrder;
use App\Models\TruckOutboundOrder;
use App\OutboundOrder;
use App\PackingMaterial;
use App\ReturnOrder;
use App\ReturnPlanEntry;
use App\Warehouse;
use App\WarehouseEntry;
use App\WarehousesStorageCommodity;
use Illuminate\Console\Command;

class InitCurrencyCommand extends Command
{
    protected $signature = 'ones:init-currency-data';

    protected $description = '一次性脚本，多币种上线后初始化各个表里面的币种参数';

    public function handle(): void
    {
        $modelLists = [
            // 大宗的商品批次表 bulk_warehouses_put_commodity_batch
            '大宗的商品批次表' => BulkWarehousesPutCommodityBatch::query(),
            // 大宗储位表 bulk_storage_histories
            '大宗储位表' => BulkStorageHistory::query(),
            // 小包储位表 warehouses_storage_commodities
            '小包储位表' => WarehousesStorageCommodity::query(),
            // 退件订单表 return_orders
            '退件订单表' => ReturnOrder::query(),
            // 大宗头程表 bulk_warehouse_entries
            '大宗头程表' => BulkWarehouseEntry::query(),
            // 退仓计划表 return_plan_entries
            '退仓计划表' => ReturnPlanEntry::query(),
            // 小包头程表 warehouse_entries
            '小包头程表' => WarehouseEntry::query(),
            // 大宗出库单 bulk_outbound_orders
            '大宗出库单' => BulkOutboundOrder::query(),
            // 小包出库单 outbound_orders
            '小包出库单' => OutboundOrder::query(),
            // 仓库
            '仓库' => Warehouse::query(),
            // 包材
            '包材' => PackingMaterial::query(),
            // 卡车询价单 truck_delivery_orders
            '卡车询价单' => TruckDeliveryOrder::query(),
            // truck_inbound_orders
            'truck_inbound_orders' => TruckInboundOrder::query(),
            // truck_outbound_orders
            'truck_outbound_orders' => TruckOutboundOrder::query(),
            // 计费详情
            '计费详情' => ChargeDetail::query(),
            // 计费计划
            '计费计划' => ChargeSchedules::query(),
        ];

        foreach ($modelLists as $modelName => $model) {
            $model->chunkById(1000, function ($rows) use ($model) {
                $updateIds = [];
                foreach ($rows as $row) {
                    if (!$row['currency']) {
                        $updateIds[] = $row->id;
                    }
                }
                $model->whereIn('id', $updateIds)->update(['currency' => Warehouse::CURRENCY_USD]);
            });
            $this->info($modelName . '：处理完毕');
        }
    }
}
