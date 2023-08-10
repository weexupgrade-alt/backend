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
//             大宗的商品批次表 bulk_warehouses_put_commodity_batch
            '大宗的商品批次表' => BulkWarehousesPutCommodityBatch::query(),
            // 大宗储位表 bulk_storage_histories
            '大宗储位表' => BulkStorageHistory::query(),
            // 小包储位表 warehouses_storage_commodities
            '小包储位表' => WarehousesStorageCommodity::query(),
            // 退件订单表 return_orders
            '退件订单表' => ReturnOrder::query(),
            // 大宗头程表 bulk_warehouse_entries
            '大宗头程表' => BulkWarehouseEntry::query(),
//             退仓计划表 return_plan_entries
            '退仓计划表' => ReturnPlanEntry::query(),
//             小包头程表 warehouse_entries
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

        $dataNum = 2;

        //大宗的商品批次表
        $index = 0;
        BulkWarehousesPutCommodityBatch::query()->withTrashed()->orderBy('id')->chunkById($dataNum, function ($rows) use (&$index, $dataNum) {
            $updateIds = [];
            foreach ($rows as $row) {
                if (empty($row->currency)) {
                    $updateIds[] = $row->id;
                }
            }
            $this->info(json_encode($updateIds));
            $this->info('正在运行大宗的商品批次表：' . ($index * $dataNum) . ' - ' . (($index + 1) * $dataNum));
            BulkWarehousesPutCommodityBatch::query()->whereIn('id', $updateIds)->withTrashed()->update(['currency' => Warehouse::CURRENCY_USD]);
            $index++;
        }, 'id');

        //大宗储位表
        $index = 0;
        BulkStorageHistory::query()->orderBy('id')->chunkById($dataNum, function ($rows) use (&$index, $dataNum) {
            $updateIds = [];
            foreach ($rows as $row) {
                if (empty($row->currency)) {
                    $updateIds[] = $row->id;
                }
            }
            $this->info(json_encode($updateIds));
            $this->info('正在运行大宗储位表：' . ($index * $dataNum) . ' - ' . (($index + 1) * $dataNum));
            BulkStorageHistory::query()->whereIn('id', $updateIds)->update(['currency' => Warehouse::CURRENCY_USD]);
            $index++;
        }, 'id');

        //小包储位表
        $index = 0;
        WarehousesStorageCommodity::query()->withTrashed()->orderBy('id')->chunkById($dataNum, function ($rows) use (&$index, $dataNum) {
            $updateIds = [];
            foreach ($rows as $row) {
                if (empty($row->currency)) {
                    $updateIds[] = $row->id;
                }
            }
            $this->info(json_encode($updateIds));
            $this->info('正在运行小包储位表：' . ($index * $dataNum) . ' - ' . (($index + 1) * $dataNum));
            WarehousesStorageCommodity::query()->whereIn('id', $updateIds)->withTrashed()->update(['currency' => Warehouse::CURRENCY_USD]);
            $index++;
        }, 'id');

        //退件订单表
        $index = 0;
        ReturnOrder::query()->withTrashed()->orderBy('id')->chunkById($dataNum, function ($rows) use (&$index, $dataNum) {
            $updateIds = [];
            foreach ($rows as $row) {
                if (empty($row->currency)) {
                    $updateIds[] = $row->id;
                }
            }
            $this->info(json_encode($updateIds));
            $this->info('正在运行退件订单表：' . ($index * $dataNum) . ' - ' . (($index + 1) * $dataNum));
            ReturnOrder::query()->whereIn('id', $updateIds)->withTrashed()->update(['currency' => Warehouse::CURRENCY_USD]);
            $index++;
        }, 'id');

        //大宗头程表
        $index = 0;
        BulkWarehouseEntry::query()->withTrashed()->orderBy('id')->chunkById($dataNum, function ($rows) use (&$index, $dataNum) {
            $updateIds = [];
            foreach ($rows as $row) {
                if (empty($row->currency)) {
                    $updateIds[] = $row->id;
                }
            }
            $this->info(json_encode($updateIds));
            $this->info('正在运行大宗头程表：' . ($index * $dataNum) . ' - ' . (($index + 1) * $dataNum));
            BulkWarehouseEntry::query()->whereIn('id', $updateIds)->withTrashed()->update(['currency' => Warehouse::CURRENCY_USD]);
            $index++;
        }, 'id');

        //退仓计划表
        $index = 0;
        ReturnPlanEntry::query()->withTrashed()->orderBy('id')->chunkById($dataNum, function ($rows) use (&$index, $dataNum) {
            $updateIds = [];
            foreach ($rows as $row) {
                if (empty($row->currency)) {
                    $updateIds[] = $row->id;
                }
            }
            $this->info(json_encode($updateIds));
            $this->info('正在运行退仓计划表：' . ($index * $dataNum) . ' - ' . (($index + 1) * $dataNum));
            ReturnPlanEntry::query()->whereIn('id', $updateIds)->withTrashed()->update(['currency' => Warehouse::CURRENCY_USD]);
            $index++;
        }, 'id');

        //小包头程表
        $index = 0;
        WarehouseEntry::query()->withTrashed()->orderBy('id')->chunkById($dataNum, function ($rows) use (&$index, $dataNum) {
            $updateIds = [];
            foreach ($rows as $row) {
                if (empty($row->currency)) {
                    $updateIds[] = $row->id;
                }
            }
            $this->info(json_encode($updateIds));
            $this->info('正在运行小包头程表：' . ($index * $dataNum) . ' - ' . (($index + 1) * $dataNum));
            WarehouseEntry::query()->whereIn('id', $updateIds)->withTrashed()->update(['currency' => Warehouse::CURRENCY_USD]);
            $index++;
        }, 'id');

        //大宗出库单
        $index = 0;
        BulkOutboundOrder::query()->withTrashed()->orderBy('id')->chunkById($dataNum, function ($rows) use (&$index, $dataNum) {
            $updateIds = [];
            foreach ($rows as $row) {
                if (empty($row->currency)) {
                    $updateIds[] = $row->id;
                }
            }
            $this->info(json_encode($updateIds));
            $this->info('正在运行大宗出库单：' . ($index * $dataNum) . ' - ' . (($index + 1) * $dataNum));
            BulkOutboundOrder::query()->whereIn('id', $updateIds)->withTrashed()->update(['currency' => Warehouse::CURRENCY_USD]);
            $index++;
        }, 'id');

        //小包出库单
        $index = 0;
        OutboundOrder::query()->withTrashed()->orderBy('id')->chunkById($dataNum, function ($rows) use (&$index, $dataNum) {
            $updateIds = [];
            foreach ($rows as $row) {
                if (empty($row->currency)) {
                    $updateIds[] = $row->id;
                }
            }
            $this->info(json_encode($updateIds));
            $this->info('正在运行小包出库单：' . ($index * $dataNum) . ' - ' . (($index + 1) * $dataNum));
            OutboundOrder::query()->whereIn('id', $updateIds)->withTrashed()->update(['currency' => Warehouse::CURRENCY_USD]);
            $index++;
        }, 'id');

        //仓库
        $index = 0;
        Warehouse::query()->orderBy('id')->chunkById($dataNum, function ($rows) use (&$index, $dataNum) {
            $updateIds = [];
            foreach ($rows as $row) {
                if (empty($row->currency)) {
                    $updateIds[] = $row->id;
                }
            }
            $this->info(json_encode($updateIds));
            $this->info('正在运行仓库：' . ($index * $dataNum) . ' - ' . (($index + 1) * $dataNum));
            Warehouse::query()->whereIn('id', $updateIds)->update(['currency' => Warehouse::CURRENCY_USD]);
            $index++;
        }, 'id');

        //包材
        $index = 0;
        PackingMaterial::query()->orderBy('id')->chunkById($dataNum, function ($rows) use (&$index, $dataNum) {
            $updateIds = [];
            foreach ($rows as $row) {
                if (empty($row->currency)) {
                    $updateIds[] = $row->id;
                }
            }
            $this->info(json_encode($updateIds));
            $this->info('正在运行包材：' . ($index * $dataNum) . ' - ' . (($index + 1) * $dataNum));
            PackingMaterial::query()->whereIn('id', $updateIds)->update(['currency' => Warehouse::CURRENCY_USD]);
            $index++;
        }, 'id');

        //卡车询价单
        $index = 0;
        TruckDeliveryOrder::query()->orderBy('id')->chunkById($dataNum, function ($rows) use (&$index, $dataNum) {
            $updateIds = [];
            foreach ($rows as $row) {
                if (empty($row->currency)) {
                    $updateIds[] = $row->id;
                }
            }
            $this->info(json_encode($updateIds));
            $this->info('正在运行卡车询价单：' . ($index * $dataNum) . ' - ' . (($index + 1) * $dataNum));
            TruckDeliveryOrder::query()->whereIn('id', $updateIds)->update(['currency' => Warehouse::CURRENCY_USD]);
            $index++;
        }, 'id');

        //truck_inbound_orders
        $index = 0;
        TruckInboundOrder::query()->orderBy('id')->chunkById($dataNum, function ($rows) use (&$index, $dataNum) {
            $updateIds = [];
            foreach ($rows as $row) {
                if (empty($row->currency)) {
                    $updateIds[] = $row->id;
                }
            }
            $this->info(json_encode($updateIds));
            $this->info('正在运行truck_inbound_orders：' . ($index * $dataNum) . ' - ' . (($index + 1) * $dataNum));
            TruckInboundOrder::query()->whereIn('id', $updateIds)->update(['currency' => Warehouse::CURRENCY_USD]);
            $index++;
        }, 'id');

        //truck_outbound_orders
        $index = 0;
        TruckOutboundOrder::query()->orderBy('id')->chunkById($dataNum, function ($rows) use (&$index, $dataNum) {
            $updateIds = [];
            foreach ($rows as $row) {
                if (empty($row->currency)) {
                    $updateIds[] = $row->id;
                }
            }
            $this->info(json_encode($updateIds));
            $this->info('正在运行truck_outbound_orders：' . ($index * $dataNum) . ' - ' . (($index + 1) * $dataNum));
            TruckOutboundOrder::query()->whereIn('id', $updateIds)->update(['currency' => Warehouse::CURRENCY_USD]);
            $index++;
        }, 'id');

        //计费详情
        $index = 0;
        ChargeDetail::query()->orderBy('id')->chunkById($dataNum, function ($rows) use (&$index, $dataNum) {
            $updateIds = [];
            foreach ($rows as $row) {
                if (empty($row->currency)) {
                    $updateIds[] = $row->id;
                }
            }
            $this->info(json_encode($updateIds));
            $this->info('正在运行计费详情：' . ($index * $dataNum) . ' - ' . (($index + 1) * $dataNum));
            ChargeDetail::query()->whereIn('id', $updateIds)->update(['currency' => Warehouse::CURRENCY_USD]);
            $index++;
        }, 'id');

        //计费计划
        $index = 0;
        ChargeSchedules::query()->orderBy('id')->chunkById($dataNum, function ($rows) use (&$index, $dataNum) {
            $updateIds = [];
            foreach ($rows as $row) {
                if (empty($row->currency)) {
                    $updateIds[] = $row->id;
                }
            }
            $this->info(json_encode($updateIds));
            $this->info('正在运行计费计划：' . ($index * $dataNum) . ' - ' . (($index + 1) * $dataNum));
            ChargeSchedules::query()->whereIn('id', $updateIds)->update(['currency' => Warehouse::CURRENCY_USD]);
            $index++;
        }, 'id');
    }
}
