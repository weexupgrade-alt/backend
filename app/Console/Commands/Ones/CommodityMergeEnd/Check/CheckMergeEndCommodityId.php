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

    public function handle()
    {
        $error = [];
        // 拿取现在的唯一产品表数据
        $uniques = collect();
        DB::table('unique_commodities')
            ->orderBy('id')
            ->chunkById(5000, function ($chunk) use (&$uniques) {
                $uniques = $uniques->merge($chunk);
            });
        $uniqueIds = $uniques->pluck('id');

        // 挨着去所有表里面去检查
        $this->info('开始检查表：warehouses_storage_commodities_backlogs');
        // warehouses_storage_commodities_backlogs
        $query = WarehousesStorageCommoditiesBacklog::query()
            ->whereNotIn('commodity_id', $uniqueIds)
            ->withTrashed();
        $result = $query->get();
        // 查看是否有不是当前产品id 的数据存在
        if ($result->first()) {
            $result->each(function ($item) use (&$error) {
                $msg = '表：warehouses_storage_commodities_backlogs，id：' . $item->id . ';依然存在旧产品ID：' . $item->commodity_id;
                $error[] = $msg;
                $this->warn($msg);
            });
        }

        // warehouses_commodities_areas
        $this->info('开始检查表：warehouses_commodities_areas');
        $query = WarehouseCommoditiesArea::query()
            ->whereNotIn('commodity_id', $uniqueIds);
        $result = $query->get();
        // 查看是否有不是当前产品id 的数据存在
        if ($result->first()) {
            $result->each(function ($item) use (&$error) {
                $msg = '表：warehouses_commodities_areas，id：' . $item->id . ';依然存在旧产品ID：' . $item->commodity_id;
                $error[] = $msg;
                $this->warn($msg);
            });
        }

        // warehouse_storage_putaway_hold_logs
        $this->info('开始检查表：warehouse_storage_putaway_hold_logs');
        $query = WarehouseStoragePutawayHoldLog::query()
            ->whereNotIn('commodity_id', $uniqueIds);
        $result = $query->get();
        // 查看是否有不是当前产品id 的数据存在
        if ($result->first()) {
            $result->each(function ($item) use (&$error) {
                $msg = '表：warehouse_storage_putaway_hold_logs，id：' . $item->id . ';依然存在旧产品ID：' . $item->commodity_id;
                $error[] = $msg;
                $this->warn($msg);
            });
        }

        // warehouse_handle_items
        $this->info('开始检查表：warehouse_handle_items');
        $query = WarehouseHandleItem::query()
            ->where('handleable_type', 'App\Commodity')
            ->whereNotIn('handleable_id', $uniqueIds);
        $result = $query->get();
        // 查看是否有不是当前产品id 的数据存在
        if ($result->first()) {
            $result->each(function ($item) use (&$error) {
                $msg = '表：warehouse_handle_items，id：' . $item->id . ';依然存在旧产品ID：' . $item->commodity_id;
                $error[] = $msg;
                $this->warn($msg);
            });
        }

        // warehouse_handle_items
        $this->info('开始检查表：warehouse_handle_items');
        $query = WarehouseHandleItem::query()
            ->where('handleable_type', 'App\BulkCommodity')
            ->whereNotIn('handleable_id', $uniqueIds);
        $result = $query->get();
        // 查看是否有不是当前产品id 的数据存在
        if ($result->first()) {
            $result->each(function ($item) use (&$error) {
                $msg = '表：warehouse_handle_items，id：' . $item->id . ';依然存在旧产品ID：' . $item->commodity_id;
                $error[] = $msg;
                $this->warn($msg);
            });
        }

        // warehouse_entries_stocktake_item
        $this->info('开始检查表：warehouse_entries_stocktake_item');
        $query = WarehouseEntriesStocktakeItem::query()
            ->whereNotIn('commodity_id', $uniqueIds);
        $result = $query->get();
        // 查看是否有不是当前产品id 的数据存在
        if ($result->first()) {
            $result->each(function ($item) use (&$error) {
                $msg = '表：warehouse_entries_stocktake_item，id：' . $item->id . ';依然存在旧产品ID：' . $item->commodity_id;
                $error[] = $msg;
                $this->warn($msg);
            });
        }

        // v2_warehouses_storages
        $this->info('开始检查表：v2_warehouses_storages');
        $query = WarehousesStorage::query()
            ->whereNotIn('commodity_id', $uniqueIds);
        $result = $query->get();
        // 查看是否有不是当前产品id 的数据存在
        if ($result->first()) {
            $result->each(function ($item) use (&$error) {
                $msg = '表：v2_warehouses_storages，id：' . $item->id . ';依然存在旧产品ID：' . $item->commodity_id;
                $error[] = $msg;
                $this->warn($msg);
            });
        }

        // warehouse_storage_tasks
        $this->info('开始检查表：warehouse_storage_tasks');
        $query = WarehouseStorageTask::query()
            ->whereNotIn('commodity_id', $uniqueIds);
        $result = $query->get();
        // 查看是否有不是当前产品id 的数据存在
        if ($result->first()) {
            $result->each(function ($item) use (&$error) {
                $msg = '表：warehouse_storage_tasks，id：' . $item->id . ';依然存在旧产品ID：' . $item->commodity_id;
                $error[] = $msg;
                $this->warn($msg);
            });
        }

        // v2_warehouse_putaway_commodity_batches
        $this->info('开始检查表：v2_warehouse_putaway_commodity_batches');
        $query = WarehousesPutCommodityBatch::query()
            ->whereNotIn('commodity_id', $uniqueIds);
        $result = $query->get();
        // 查看是否有不是当前产品id 的数据存在
        if ($result->first()) {
            $result->each(function ($item) use (&$error) {
                $msg = '表：v2_warehouse_putaway_commodity_batches，id：' . $item->id . ';依然存在旧产品ID：' . $item->commodity_id;
                $error[] = $msg;
                $this->warn($msg);
            });
        }


        // v2_commodity_warehouses
        $this->info('开始检查表：v2_commodity_warehouses');
        $query = CommodityWarehouse::query()
            ->whereNotIn('commodity_id', $uniqueIds)
            ->withTrashed();
        $result = $query->get();
        // 查看是否有不是当前产品id 的数据存在
        if ($result->first()) {
            $result->each(function ($item) use (&$error) {
                $msg = '表：v2_commodity_warehouses，id：' . $item->id . ';依然存在旧产品ID：' . $item->commodity_id;
                $error[] = $msg;
                $this->warn($msg);
            });
        }

        // v2_warehouses_storage_box_commodities
        $this->info('开始检查表：v2_warehouses_storage_box_commodities');
        $query = WarehousesStorageCommodity::query()
            ->whereNotIn('commodity_id', $uniqueIds)
            ->withTrashed();
        $result = $query->get();
        // 查看是否有不是当前产品id 的数据存在
        if ($result->first()) {
            $result->each(function ($item) use (&$error) {
                $msg = '表：v2_warehouses_storage_box_commodities，id：' . $item->id . ';依然存在旧产品ID：' . $item->commodity_id;
                $error[] = $msg;
                $this->warn($msg);
            });
        }

        // recommend_warehouses_storage
        $this->info('开始检查表：recommend_warehouses_storage');
        $query = RecommendWarehouseStorage::query()
            ->whereNotIn('commodity_id', $uniqueIds);
        $result = $query->get();
        // 查看是否有不是当前产品id 的数据存在
        if ($result->first()) {
            $result->each(function ($item) use (&$error) {
                $msg = '表：recommend_warehouses_storage，id：' . $item->id . ';依然存在旧产品ID：' . $item->commodity_id;
                $error[] = $msg;
                $this->warn($msg);
            });
        }

        // charge_details
        $this->info('开始检查表：charge_details');
        $query = ChargeDetail::query()
            ->where('chargeable_type', 'App\Commodity')
            ->whereNotIn('chargeable_id', $uniqueIds);
        $result = $query->get();
        // 查看是否有不是当前产品id 的数据存在
        if ($result->first()) {
            $result->each(function ($item) use (&$error) {
                $msg = '表：charge_details，id：' . $item->id . ';依然存在旧产品ID：' . $item->commodity_id;
                $error[] = $msg;
                $this->warn($msg);
            });
        }

        // charge_details
        $this->info('开始检查表：charge_details');
        $query = ChargeDetail::query()
            ->where('chargeable_type', 'App\BulkCommodity')
            ->whereNotIn('chargeable_id', $uniqueIds);
        $result = $query->get();
        // 查看是否有不是当前产品id 的数据存在
        if ($result->first()) {
            $result->each(function ($item) use (&$error) {
                $msg = '表：charge_details，id：' . $item->id . ';依然存在旧产品ID：' . $item->commodity_id;
                $error[] = $msg;
                $this->warn($msg);
            });
        }

        // v2_warehouse_entry_box_items
        $this->info('开始检查表：v2_warehouse_entry_box_items');
        $query = WarehouseEntryBoxItem::query()
            ->whereNotIn('commodity_id', $uniqueIds);
        $result = $query->get();
        // 查看是否有不是当前产品id 的数据存在
        if ($result->first()) {
            $result->each(function ($item) use (&$error) {
                $msg = '表：v2_warehouse_entry_box_items，id：' . $item->id . ';依然存在旧产品ID：' . $item->commodity_id;
                $error[] = $msg;
                $this->warn($msg);
            });
        }

        // audits_2024
        $this->info('开始检查表：audits_2024');
        $query = DB::table('audits_2024')
            ->where('auditable_type', 'App\Commodity')
            ->whereNotIn('auditable_id', $uniqueIds);
        $result = $query->get();
        // 查看是否有不是当前产品id 的数据存在
        if ($result->first()) {
            $result->each(function ($item) use (&$error) {
                $msg = '表：audits_2024，id：' . $item->id . ';依然存在旧产品ID：' . $item->commodity_id;
                $error[] = $msg;
                $this->warn($msg);
            });
        }

        // commodity_discards
        $this->info('开始检查表：commodity_discards');
        $query = CommodityDiscard::query()
            ->whereNotIn('commodity_id', $uniqueIds);
        $result = $query->get();
        // 查看是否有不是当前产品id 的数据存在
        if ($result->first()) {
            $result->each(function ($item) use (&$error) {
                $msg = '表：commodity_discards，id：' . $item->id . ';依然存在旧产品ID：' . $item->commodity_id;
                $error[] = $msg;
                $this->warn($msg);
            });
        }

        // order_items
        $this->info('开始检查表：order_items');
        $query = OrderItem::query()
            ->whereNotIn('commodity_id', $uniqueIds);
        $result = $query->get();
        // 查看是否有不是当前产品id 的数据存在
        if ($result->first()) {
            $result->each(function ($item) use (&$error) {
                $msg = '表：order_items，id：' . $item->id . ';依然存在旧产品ID：' . $item->commodity_id;
                $error[] = $msg;
                $this->warn($msg);
            });
        }

        // robot_order_job_tasks
        $this->info('开始检查表：robot_order_job_tasks');
        $query = RobotOrderJobTask::query()
            ->whereNotIn('commodity_id', $uniqueIds);
        $result = $query->get();
        // 查看是否有不是当前产品id 的数据存在
        if ($result->first()) {
            $result->each(function ($item) use (&$error) {
                $msg = '表：robot_order_job_tasks，id：' . $item->id . ';依然存在旧产品ID：' . $item->commodity_id;
                $error[] = $msg;
                $this->warn($msg);
            });
        }

        // robot_putaway_job_tasks
        $this->info('开始检查表：robot_putaway_job_tasks');
        $query = RobotPutawayJobTask::query()
            ->whereNotIn('commodity_id', $uniqueIds);
        $result = $query->get();
        // 查看是否有不是当前产品id 的数据存在
        if ($result->first()) {
            $result->each(function ($item) use (&$error) {
                $msg = '表：robot_putaway_job_tasks，id：' . $item->id . ';依然存在旧产品ID：' . $item->commodity_id;
                $error[] = $msg;
                $this->warn($msg);
            });
        }

        // return_plan_entry_box_items
        $this->info('开始检查表：return_plan_entry_box_items');
        $query = ReturnPlanEntryBoxItem::query()
            ->whereNotIn('commodity_id', $uniqueIds);
        $result = $query->get();
        // 查看是否有不是当前产品id 的数据存在
        if ($result->first()) {
            $result->each(function ($item) use (&$error) {
                $msg = '表：return_plan_entry_box_items，id：' . $item->id . ';依然存在旧产品ID：' . $item->commodity_id;
                $error[] = $msg;
                $this->warn($msg);
            });
        }

        // bulk_outbound_order_delivery_temp_items
        $this->info('开始检查表：bulk_outbound_order_delivery_temp_items');
        $query = BulkOutboundOrderDeliveryTempItem::query()
            ->whereNotIn('commodity_id', $uniqueIds);
        $result = $query->get();
        // 查看是否有不是当前产品id 的数据存在
        if ($result->first()) {
            $result->each(function ($item) use (&$error) {
                $msg = '表：bulk_outbound_order_delivery_temp_items，id：' . $item->id . ';依然存在旧产品ID：' . $item->commodity_id;
                $error[] = $msg;
                $this->warn($msg);
            });
        }

        // bulk_outbound_order_delivery_temp_boxes
        $this->info('开始检查表：bulk_outbound_order_delivery_temp_boxes');
        $query = BulkOutboundOrderDeliveryTempBox::query()
            ->whereNotIn('commodity_id', $uniqueIds);
        $result = $query->get();
        // 查看是否有不是当前产品id 的数据存在
        if ($result->first()) {
            $result->each(function ($item) use (&$error) {
                $msg = '表：bulk_outbound_order_delivery_temp_boxes，id：' . $item->id . ';依然存在旧产品ID：' . $item->commodity_id;
                $error[] = $msg;
                $this->warn($msg);
            });
        }

        // bulk_outbound_order_delivery_items
        $this->info('开始检查表：bulk_outbound_order_delivery_items');
        $query = BulkOutboundOrderDeliveryItem::query()
            ->whereNotIn('commodity_id', $uniqueIds);
        $result = $query->get();
        // 查看是否有不是当前产品id 的数据存在
        if ($result->first()) {
            $result->each(function ($item) use (&$error) {
                $msg = '表：bulk_outbound_order_delivery_items，id：' . $item->id . ';依然存在旧产品ID：' . $item->commodity_id;
                $error[] = $msg;
                $this->warn($msg);
            });
        }

        // bulk_outbound_order_delivery_box_items
        $this->info('开始检查表：bulk_outbound_order_delivery_box_items');
        $query = BulkOutboundOrderDeliveryBoxItem::query()
            ->whereNotIn('commodity_id', $uniqueIds);
        $result = $query->get();
        // 查看是否有不是当前产品id 的数据存在
        if ($result->first()) {
            $result->each(function ($item) use (&$error) {
                $msg = '表：bulk_outbound_order_delivery_box_items，id：' . $item->id . ';依然存在旧产品ID：' . $item->commodity_id;
                $error[] = $msg;
                $this->warn($msg);
            });
        }

        // bulk_commodity_discards
        $this->info('开始检查表：bulk_commodity_discards');
        $query = BulkCommodityDiscard::query()
            ->whereNotIn('commodity_id', $uniqueIds);
        $result = $query->get();
        // 查看是否有不是当前产品id 的数据存在
        if ($result->first()) {
            $result->each(function ($item) use (&$error) {
                $msg = '表：bulk_commodity_discards，id：' . $item->id . ';依然存在旧产品ID：' . $item->commodity_id;
                $error[] = $msg;
                $this->warn($msg);
            });
        }

        // audits_2024
        $this->info('开始检查表：audits_2024');
        $query = DB::table('audits_2024')
            ->where('auditable_type', 'App\BulkCommodity')
            ->whereNotIn('auditable_id', $uniqueIds);
        $result = $query->get();
        // 查看是否有不是当前产品id 的数据存在
        if ($result->first()) {
            $result->each(function ($item) use (&$error) {
                $msg = '表：audits_2024，id：' . $item->id . ';依然存在旧产品ID：' . $item->commodity_id;
                $error[] = $msg;
                $this->warn($msg);
            });
        }

        if (count($error) > 0) {
            Feishu::sendNotifyText(implode(PHP_EOL, $error), Feishu::LEVEL_ERROR);
        }
    }
}