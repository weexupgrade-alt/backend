<?php

namespace App\Console\Commands\Export;

use App\InventoryLog;
use App\Services\ExcelWriter\OutboundOrderWriter;
use App\OrderAddress;
use App\OutboundOrder;
use League\Csv\Writer;
use Illuminate\Console\Command;

class CommodityStorageRecords extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'export:commodity-storage-records
                            {--skip=0} {--limit=0} {--step=0} {--save=0}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '导出小包产品库存列表';

    /**
     * Create a new command instance.
     *
     * @return void
     */
    public function __construct()
    {
        parent::__construct();
    }

    /**
     * Execute the console command.
     *
     * @return mixed
     */
    public function handle()
    {
        ini_set('memory_limit', '8G');

        $warehouses = \App\Warehouse::all();
        $userIds = [
            82538, 82380, 82133, 82365, 82086, 82430, 82493, 82461, 82499,
        ];

        $first = true;

        foreach ($warehouses as $warehouse) {
            $warehouseId = $warehouse->id;

            $resources = \App\Commodity::query()
                ->select(
                    [
                        "commodities.*",
                        "warehouse_storage_rakes.container_id as rack_container_id",
                        "warehouse_storage_rakes.count as rack_count",
                        "warehouse_storage_stacks.container_id as stack_container_id",
                        "warehouse_storage_stacks.count as stack_count",
                        "commodity_warehouses.sorting_count as sorting_count"
                    ]
                )
                ->orderBy('commodities.id')
                ->whereIn('user_id', $userIds)
                ->leftJoin('warehouse_storage_rakes', function ($join) use ($warehouseId) {
                    $join->on('warehouse_storage_rakes.commodity_id', '=', 'commodities.id')
                        ->where('warehouse_storage_rakes.warehouse_id', $warehouseId);
                })
                ->leftJoin('warehouse_storage_stacks', function ($join) use ($warehouseId) {
                    $join->on('warehouse_storage_stacks.commodity_id', '=', 'commodities.id')
                        ->where('warehouse_storage_stacks.warehouse_id', $warehouseId);
                })
                ->leftJoin('commodity_warehouses', function ($join) use ($warehouseId) {
                    $join->on('commodity_warehouses.commodity_id', '=', 'commodities.id')
                        ->where('commodity_warehouses.warehouse_id', $warehouseId);
                })
                ->get();

            $need_counts = \DB::select(
                "
select order_items.commodity_id,SUM(count) as need_count
from order_items
     left join outbound_orders on order_items.orderable_id = outbound_orders.id
where outbound_orders.deleted_at IS NULL
    and order_items.orderable_type = 'App\OutboundOrder'
    and outbound_orders.state = 'waiting_for_sort'
    and outbound_orders.warehouse_id = {$warehouseId}
group by order_items.commodity_id;
"
            );
            $need_counts = array_column($need_counts, 'need_count', "commodity_id");

            $shipping_counts = \DB::select(
                "
select warehouse_entry_box_items.commodity_id,SUM(count) as shipping_count
from warehouse_entry_box_items
         left join warehouse_entry_boxes on warehouse_entry_boxes.id = warehouse_entry_box_items.box_id
         left join warehouse_entries on warehouse_entries.id = warehouse_entry_boxes.entry_id
where warehouse_entries.state = 'shipping'
  and warehouse_entries.deleted_at IS NULL
  and warehouse_entries.warehouse_id = {$warehouseId}
group by warehouse_entry_box_items.commodity_id;
        "
            );

            $shipping_counts = array_column($shipping_counts, 'shipping_count', "commodity_id");

            foreach ($resources as $item) {
                $item->need_count     = key_exists($item->id, $need_counts) ? $need_counts[$item->id] : 0;
                $item->shipping_count = key_exists($item->id, $shipping_counts) ? $shipping_counts[$item->id] : 0;
                $item->rack_count     = $item->rack_count ? $item->rack_count : 0;
                $item->stack_count    = $item->stack_count ? $item->stack_count : 0;
                $item->in_stock_count = $item->rack_count + $item->stack_count;

                // 在途数+在库数+在分拣数+等待分拣数=0；不导出；
                if (($item->shipping_count + $item->in_stock_count + $item->sorting_count + $item->need_count) == 0) {
                    continue;
                }

                if ($first) {
                    $this->line("Barcode,SKU,UserID,ShippingCount,InStockCount,SortingCount,OutOfStockCount,RackCount,RackContainer,StackCount,StackContainer,WarehouseID");
                    $first = false;
                }

                $this->line(implode(',', [
                    $item->barCode,
                    $item->SKU,
                    $item->user_id,
                    $item->shipping_count,
                    $item->in_stock_count,
                    $item->sorting_count,
                    ($item->in_stock_count - $item->need_count),
                    $item->rack_count,
                    ($item->rack_container_id ?? '无'),
                    $item->stack_count,
                    $item->stack_container_id,
                    $warehouseId,
                ]));
            }
        }
    }
}
