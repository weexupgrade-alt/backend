<?php

namespace App\Console\Commands\Ones\CommodityMergeEnd\Check;

use App\BulkCommodityDiscard;
use App\BulkOutboundOrderDeliveryBoxItem;
use App\BulkOutboundOrderDeliveryItem;
use App\BulkOutboundOrderDeliveryTempBox;
use App\BulkOutboundOrderDeliveryTempItem;
use App\ChargeDetail;
use App\CommodityDiscard;
use App\CommodityWarehouse;
use App\Helper;
use App\Models\RobotOrderJobTask;
use App\Models\RobotPutawayJobTask;
use App\Models\WarehousesStorageCommoditiesBacklog;
use App\Models\WarehouseStoragePutawayHoldLog;
use App\Models\WarehouseStorageTask;
use App\OrderItem;
use App\RecommendWarehouseStorage;
use App\ReturnPlanEntryBoxItem;
use App\Services\Notify\Feishu;
use App\StorageBox;
use App\WarehouseCommoditiesArea;
use App\WarehouseEntriesStocktakeItem;
use App\WarehouseEntryBoxItem;
use App\WarehouseHandleItem;
use App\WarehousesPutCommodityBatch;
use App\WarehousesStorage;
use App\WarehousesStorageCommodity;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class CheckMergeEndCommodityId extends Command
{
    protected $signature = 'ones:commodity-merge-end:check-merge-end-commodity-id';

    protected $description = '产品最终合并结束之后，检查系统内是否还存在老的产品id';

    public function existeCommodityisOld($commodityId)
    {
        return DB::table('v2_commodities')
            ->where([
                'id' => $commodityId,
            ])
            ->whereNull('deleted_at')
            ->exists();
    }

    public function handle()
    {
        $error = [];
        // 拿取现在的唯一产品表数据
//        $uniques = collect();
//        DB::table('unique_commodities')
//            ->orderBy('id')
//            ->chunkById(5000, function ($chunk) use (&$uniques) {
//                $uniques = $uniques->merge($chunk);
//            });
//        $uniqueIds = $uniques->pluck('id');

        // 挨着去所有表里面去检查
        $this->info('开始检查表：warehouses_storage_commodities_backlogs');
        // warehouses_storage_commodities_backlogs
        $query = WarehousesStorageCommoditiesBacklog::query()
            ->select(['warehouses_storage_commodities_backlogs.*'])
            ->leftJoin('unique_commodities', 'warehouses_storage_commodities_backlogs.commodity_id', '=', 'unique_commodities.id')
            ->whereNull('unique_commodities.id')
            ->withTrashed();
        // 查看是否有不是当前产品id 的数据存在
        if ($result = $query->first()) {
            if ($this->existeCommodityisOld($result->commodity)) {
                $msg = '表：warehouses_storage_commodities_backlogs，id：' . $result->id . ';依然存在旧产品ID：' . $result->commodity_id;
                $error[] = $msg;
                $this->warn($msg);
            }
        }

        // warehouses_commodities_areas
        $this->info('开始检查表：warehouses_commodities_areas');
        $query = WarehouseCommoditiesArea::query()
            ->select(['warehouses_commodities_areas.*'])
            ->leftJoin('unique_commodities', 'warehouses_commodities_areas.commodity_id', '=', 'unique_commodities.id')
            ->whereNull('unique_commodities.id');
        // 查看是否有不是当前产品id 的数据存在
        if ($result = $query->first()) {
            if ($this->existeCommodityisOld($result->commodity_id)) {
                // 这里在查一下，如果旧的产品id 已经在合并之前被删除了，那么不进行报错
                $msg = '表：warehouses_commodities_areas，id：' . $result->id . ';依然存在旧产品ID：' . $result->commodity_id;
                $error[] = $msg;
                $this->warn($msg);
            }
        }

        // warehouse_storage_putaway_hold_logs
        $this->info('开始检查表：warehouse_storage_putaway_hold_logs');
        $query = WarehouseStoragePutawayHoldLog::query()
            ->select(['warehouse_storage_putaway_hold_logs.*'])
            ->leftJoin('unique_commodities', 'warehouse_storage_putaway_hold_logs.commodity_id', '=', 'unique_commodities.id')
            ->whereNull('unique_commodities.id');
        // 查看是否有不是当前产品id 的数据存在
        if ($result = $query->first()) {
            if ($this->existeCommodityisOld($result->commodity_id)) {
                $msg = '表：warehouse_storage_putaway_hold_logs，id：' . $result->id . ';依然存在旧产品ID：' . $result->commodity_id;
                $error[] = $msg;
                $this->warn($msg);
            }
        }

        // warehouse_handle_items
        $this->info('开始检查表：warehouse_handle_items');
        $query = WarehouseHandleItem::query()
            ->select(['warehouse_handle_items.*'])
            ->whereIn('handleable_type', ['App\Commodity', 'App\BulkCommodity'])
            ->leftJoin('unique_commodities', 'warehouse_handle_items.handleable_id', '=', 'unique_commodities.id')
            ->whereNull('unique_commodities.id');
        // 查看是否有不是当前产品id 的数据存在
        if ($result = $query->first()) {
            if ($this->existeCommodityisOld($result->handleable_id)) {
                $msg = '表：warehouse_handle_items，id：' . $result->id . ';依然存在旧产品ID：' . $result->handleable_id;
                $error[] = $msg;
                $this->warn($msg);
            }
        }

        // warehouse_entries_stocktake_item
        $this->info('开始检查表：warehouse_entries_stocktake_item');
        $query = WarehouseEntriesStocktakeItem::query()
            ->select(['warehouse_entries_stocktake_item.*'])
            ->leftJoin('unique_commodities', 'warehouse_entries_stocktake_item.commodity_id', '=', 'unique_commodities.id')
            ->whereNull('unique_commodities.id');
        // 查看是否有不是当前产品id 的数据存在
        if ($result = $query->first()) {
            if ($this->existeCommodityisOld($result->commodity_id)) {
                $msg = '表：warehouse_entries_stocktake_item，id：' . $result->id . ';依然存在旧产品ID：' . $result->commodity_id;
                $error[] = $msg;
                $this->warn($msg);
            }
        }

        // v2_warehouses_storages
        $this->info('开始检查表：v2_warehouses_storages');
        $query = WarehousesStorage::query()
            ->select(['v2_warehouses_storages.*'])
            ->leftJoin('unique_commodities', 'v2_warehouses_storages.commodity_id', '=', 'unique_commodities.id')
            ->whereNull('unique_commodities.id');
        // 查看是否有不是当前产品id 的数据存在
        if ($result = $query->first()) {
            if ($this->existeCommodityisOld($result->commodity_id)) {
                $msg = '表：v2_warehouses_storages，id：' . $result->id . ';依然存在旧产品ID：' . $result['commodity_id'];
                $error[] = $msg;
                $this->warn($msg);
            }
        }

        // warehouse_storage_tasks
        $this->info('开始检查表：warehouse_storage_tasks');
        $query = WarehouseStorageTask::query()
            ->select(['warehouse_storage_tasks.*'])
            ->leftJoin('unique_commodities', 'warehouse_storage_tasks.commodity_id', '=', 'unique_commodities.id')
            ->whereNull('unique_commodities.id');
        // 查看是否有不是当前产品id 的数据存在
        if ($result = $query->first()) {
            if ($this->existeCommodityisOld($result->commodity_id)) {
                $msg = '表：warehouse_storage_tasks，id：' . $result->id . ';依然存在旧产品ID：' . $result->commodity_id;
                $error[] = $msg;
                $this->warn($msg);
            }
        }

        // v2_warehouse_putaway_commodity_batches
        $this->info('开始检查表：v2_warehouse_putaway_commodity_batches');
        $query = WarehousesPutCommodityBatch::query()
            ->select(['v2_warehouse_putaway_commodity_batches.*'])
            ->leftJoin('unique_commodities', 'v2_warehouse_putaway_commodity_batches.commodity_id', '=', 'unique_commodities.id')
            ->whereNull('unique_commodities.id');
        // 查看是否有不是当前产品id 的数据存在
        if ($result = $query->first()) {
            if ($this->existeCommodityisOld($result->commodity_id)) {
                $msg = '表：v2_warehouse_putaway_commodity_batches，id：' . $result->id . ';依然存在旧产品ID：' . $result->commodity_id;
                $error[] = $msg;
                $this->warn($msg);
            }
        }


        // v2_commodity_warehouses
        $this->info('开始检查表：v2_commodity_warehouses');
        $query = CommodityWarehouse::query()
            ->select(['v2_commodity_warehouses.*'])
            ->leftJoin('unique_commodities', 'v2_commodity_warehouses.commodity_id', '=', 'unique_commodities.id')
            ->whereNull('unique_commodities.id');
        // 查看是否有不是当前产品id 的数据存在
        if ($result = $query->first()) {
            if ($this->existeCommodityisOld($result->commodity_id)) {
                $msg = '表：v2_commodity_warehouses，id：' . $result->id . ';依然存在旧产品ID：' . $result->commodity_id;
                $error[] = $msg;
                $this->warn($msg);
            }
        }

        // v2_warehouses_storage_box_commodities
        $this->info('开始检查表：v2_warehouses_storage_box_commodities');
        $query = WarehousesStorageCommodity::query()
            ->select(['v2_warehouses_storage_box_commodities.*'])
            ->leftJoin('unique_commodities', 'v2_warehouses_storage_box_commodities.commodity_id', '=', 'unique_commodities.id')
            ->whereNull('unique_commodities.id');
        // 查看是否有不是当前产品id 的数据存在
        if ($result = $query->first()) {
            if ($this->existeCommodityisOld($result->commodity_id)) {
                $msg = '表：v2_warehouses_storage_box_commodities，id：' . $result->id . ';依然存在旧产品ID：' . $result->commodity_id;
                $error[] = $msg;
                $this->warn($msg);
            }
        }

        // recommend_warehouses_storage
        $this->info('开始检查表：recommend_warehouses_storage');
        $query = RecommendWarehouseStorage::query()
            ->select(['recommend_warehouses_storage.*'])
            ->leftJoin('unique_commodities', 'recommend_warehouses_storage.commodity_id', '=', 'unique_commodities.id')
            ->whereNull('unique_commodities.id');
        // 查看是否有不是当前产品id 的数据存在
        if ($result = $query->first()) {
            if ($this->existeCommodityisOld($result->commodity_id)) {
                $msg = '表：recommend_warehouses_storage，id：' . $result->id . ';依然存在旧产品ID：' . $result->commodity_id;
                $error[] = $msg;
                $this->warn($msg);
            }
        }

        // charge_details
        $this->info('开始检查表：charge_details');
        $query = ChargeDetail::query()
            ->select(['charge_details.*'])
            ->whereIn('chargeable_type', ['App\Commodity', 'App\BulkCommodity'])
            ->leftJoin('unique_commodities', 'charge_details.chargeable_id', '=', 'unique_commodities.id')
            ->whereNull('unique_commodities.id');
        // 查看是否有不是当前产品id 的数据存在
        if ($result = $query->first()) {
            if ($this->existeCommodityisOld($result->chargeable_id)) {
                $msg = '表：charge_details，id：' . $result->id . ';依然存在旧产品ID：' . $result->chargeable_id;
                $error[] = $msg;
                $this->warn($msg);
            }
        }

        // v2_warehouse_entry_box_items
        $this->info('开始检查表：v2_warehouse_entry_box_items');
        $query = WarehouseEntryBoxItem::query()
            ->select(['v2_warehouse_entry_box_items.*'])
            ->leftJoin('unique_commodities', 'v2_warehouse_entry_box_items.commodity_id', '=', 'unique_commodities.id')
            ->whereNull('unique_commodities.id');
        // 查看是否有不是当前产品id 的数据存在
        if ($result = $query->first()) {
            if ($this->existeCommodityisOld($result->commodity_id)) {
                $msg = '表：v2_warehouse_entry_box_items，id：' . $result->id . ';依然存在旧产品ID：' . $result->commodity_id;
                $error[] = $msg;
                $this->warn($msg);
            }
        }

        // audits_2024
//        $this->info('开始检查表：audits_2024');
//        $query = DB::table('audits_2024')
//            ->whereIn('auditable_type', ['App\Commodity', 'App\BulkCommodity'])
//            ->leftJoin('unique_commodities', function ($join) {
////                'audits_2024.auditable_id', '=', 'unique_commodities.id'
//                $join->on(DB::raw('audits_2024.auditable_id::BIGINT'), '=', 'unique_commodities.id');
//            })
//            ->whereNull('unique_commodities.id');
//        $result = $query->get();
//        // 查看是否有不是当前产品id 的数据存在
//        if ($result = $query->first()) {
//            $msg = '表：audits_2024，id：' . $result->id . ';依然存在旧产品ID：' . $result->auditable_id;
//            $error[] = $msg;
//            $this->warn($msg);
//        }

        // commodity_discards
        $this->info('开始检查表：commodity_discards');
        $query = CommodityDiscard::query()
            ->select(['commodity_discards.*'])
            ->leftJoin('unique_commodities', 'commodity_discards.commodity_id', '=', 'unique_commodities.id')
            ->whereNull('unique_commodities.id');
        // 查看是否有不是当前产品id 的数据存在
        if ($result = $query->first()) {
            if ($this->existeCommodityisOld($result->commodity_id)) {
                $msg = '表：commodity_discards，id：' . $result->id . ';依然存在旧产品ID：' . $result->commodity_id;
                $error[] = $msg;
                $this->warn($msg);
            }
        }

        // order_items
        $this->info('开始检查表：order_items');
        $query = OrderItem::query()
            ->select(['order_items.*'])
            ->leftJoin('unique_commodities', 'order_items.commodity_id', '=', 'unique_commodities.id')
            ->whereNull('unique_commodities.id');
        // 查看是否有不是当前产品id 的数据存在
        if ($result = $query->first()) {
            if ($this->existeCommodityisOld($result->commodity_id)) {
                $msg = '表：order_items，id：' . $result->id . ';依然存在旧产品ID：' . $result->commodity_id;
                $error[] = $msg;
                $this->warn($msg);
            }
        }

        // robot_order_job_tasks
        $this->info('开始检查表：robot_order_job_tasks');
        $query = RobotOrderJobTask::query()
            ->select(['robot_order_job_tasks.*'])
            ->leftJoin('unique_commodities', 'robot_order_job_tasks.commodity_id', '=', 'unique_commodities.id')
            ->whereNull('unique_commodities.id');
        // 查看是否有不是当前产品id 的数据存在
        if ($result = $query->first()) {
            if ($this->existeCommodityisOld($result->commodity_id)) {
                $msg = '表：robot_order_job_tasks，id：' . $result->id . ';依然存在旧产品ID：' . $result->commodity_id;
                $error[] = $msg;
                $this->warn($msg);
            }
        }

        // robot_putaway_job_tasks
        $this->info('开始检查表：robot_putaway_job_tasks');
        $query = RobotPutawayJobTask::query()
            ->select(['robot_putaway_job_tasks.*'])
            ->leftJoin('unique_commodities', 'robot_putaway_job_tasks.commodity_id', '=', 'unique_commodities.id')
            ->whereNull('unique_commodities.id');
        // 查看是否有不是当前产品id 的数据存在
        if ($result = $query->first()) {
            if ($this->existeCommodityisOld($result->commodity_id)) {
                $msg = '表：robot_putaway_job_tasks，id：' . $result->id . ';依然存在旧产品ID：' . $result->commodity_id;
                $error[] = $msg;
                $this->warn($msg);
            }
        }

        // return_plan_entry_box_items
        $this->info('开始检查表：return_plan_entry_box_items');
        $query = ReturnPlanEntryBoxItem::query()
            ->select(['return_plan_entry_box_items.*'])
            ->leftJoin('unique_commodities', 'return_plan_entry_box_items.commodity_id', '=', 'unique_commodities.id')
            ->whereNull('unique_commodities.id');
        // 查看是否有不是当前产品id 的数据存在
        if ($result = $query->first()) {
            if ($this->existeCommodityisOld($result->commodity_id)) {
                $msg = '表：return_plan_entry_box_items，id：' . $result->id . ';依然存在旧产品ID：' . $result->commodity_id;
                $error[] = $msg;
                $this->warn($msg);
            }
        }

        // bulk_outbound_order_delivery_temp_items
        $this->info('开始检查表：bulk_outbound_order_delivery_temp_items');
        $query = BulkOutboundOrderDeliveryTempItem::query()
            ->select(['bulk_outbound_order_delivery_temp_items.*'])
            ->leftJoin('unique_commodities', 'bulk_outbound_order_delivery_temp_items.commodity_id', '=', 'unique_commodities.id')
            ->whereNull('unique_commodities.id');
        // 查看是否有不是当前产品id 的数据存在
        if ($result = $query->first()) {
            if ($this->existeCommodityisOld($result->commodity_id)) {
                $msg = '表：bulk_outbound_order_delivery_temp_items，id：' . $result->id . ';依然存在旧产品ID：' . $result->commodity_id;
                $error[] = $msg;
                $this->warn($msg);
            }
        }

        // bulk_outbound_order_delivery_temp_boxes
        $this->info('开始检查表：bulk_outbound_order_delivery_temp_boxes');
        $query = BulkOutboundOrderDeliveryTempBox::query()
            ->select(['bulk_outbound_order_delivery_temp_boxes.*'])
            ->leftJoin('unique_commodities', 'bulk_outbound_order_delivery_temp_boxes.commodity_id', '=', 'unique_commodities.id')
            ->whereNull('unique_commodities.id');
        // 查看是否有不是当前产品id 的数据存在
        if ($result = $query->first()) {
            if ($this->existeCommodityisOld($result->commodity_id)) {
                $msg = '表：bulk_outbound_order_delivery_temp_boxes，id：' . $result->id . ';依然存在旧产品ID：' . $result->commodity_id;
                $error[] = $msg;
                $this->warn($msg);
            }
        }

        // bulk_outbound_order_delivery_items
        $this->info('开始检查表：bulk_outbound_order_delivery_items');
        $query = BulkOutboundOrderDeliveryItem::query()
            ->select(['bulk_outbound_order_delivery_items.*'])
            ->leftJoin('unique_commodities', 'bulk_outbound_order_delivery_items.commodity_id', '=', 'unique_commodities.id')
            ->whereNull('unique_commodities.id');
        // 查看是否有不是当前产品id 的数据存在
        if ($result = $query->first()) {
            if ($this->existeCommodityisOld($result->commodity_id)) {
                $msg = '表：bulk_outbound_order_delivery_items，id：' . $result->id . ';依然存在旧产品ID：' . $result->commodity_id;
                $error[] = $msg;
                $this->warn($msg);
            }
        }

        // bulk_outbound_order_delivery_box_items
        $this->info('开始检查表：bulk_outbound_order_delivery_box_items');
        $query = BulkOutboundOrderDeliveryBoxItem::query()
            ->select(['bulk_outbound_order_delivery_box_items.*'])
            ->leftJoin('unique_commodities', 'bulk_outbound_order_delivery_box_items.commodity_id', '=', 'unique_commodities.id')
            ->whereNull('unique_commodities.id');
        // 查看是否有不是当前产品id 的数据存在
        if ($result = $query->first()) {
            if ($this->existeCommodityisOld($result->commodity_id)) {
                $msg = '表：bulk_outbound_order_delivery_box_items，id：' . $result->id . ';依然存在旧产品ID：' . $result->commodity_id;
                $error[] = $msg;
                $this->warn($msg);
            }
        }

        // bulk_commodity_discards
        $this->info('开始检查表：bulk_commodity_discards');
        $query = BulkCommodityDiscard::query()
            ->select(['bulk_commodity_discards.*'])
            ->leftJoin('unique_commodities', 'bulk_commodity_discards.commodity_id', '=', 'unique_commodities.id')
            ->whereNull('unique_commodities.id');
        // 查看是否有不是当前产品id 的数据存在
        if ($result = $query->first()) {
            if ($this->existeCommodityisOld($result->commodity_id)) {
                $msg = '表：bulk_commodity_discards，id：' . $result->id . ';依然存在旧产品ID：' . $result->commodity_id;
                $error[] = $msg;
                $this->warn($msg);
            }
        }

        if (count($error) > 0) {
//            Feishu::sendNotifyText(implode(PHP_EOL, $error), Feishu::LEVEL_ERROR);
        }
    }
}
