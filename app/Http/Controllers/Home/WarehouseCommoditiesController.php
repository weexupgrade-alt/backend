<?php

namespace App\Http\Controllers\Home;

use App\Commodity;
use App\Services\ExcelWriter\WarehouseCommodityHomeWriter;
use Auth;
use DB;
use Illuminate\Http\Request;

class WarehouseCommoditiesController extends BaseController
{
    public function index(Request $request)
    {
        $barCode     = $request->input('barCode');
        $chineseName = $request->input('chineseName');
        $englishName = $request->input('englishName');
        $exportExcel = $request->input('exportExcel', false);
        $warehouseId = $request->input('warehouseId', Commodity::currentWarehouse());

        $userId = Auth::user()->id;

        $commodityQuery = Commodity::query()
            ->orderBy('commodities.id')
            ->select(
                [
                    "commodities.*",
                    // "warehouse_storage_rakes.container_id as rack_container_id",
                    // "warehouse_storage_rakes.count as rack_count",
                    // "warehouse_storage_stacks.container_id as stack_container_id",
                    // "warehouse_storage_stacks.count as stack_count",
                    "warehouses_storages.container_id",
                ]
            )
            ->where('commodities.user_id', $userId)
            // ->leftJoin('warehouse_storage_rakes',
            //     function ($join) use ($warehouseId) {
            //         $join->on('warehouse_storage_rakes.commodity_id', '=', 'commodities.id')
            //             ->where('warehouse_storage_rakes.warehouse_id', $warehouseId);
            //     })
            // ->leftJoin('warehouse_storage_stacks',
            //     function ($join) use ($warehouseId) {
            //         $join->on('warehouse_storage_stacks.commodity_id', '=', 'commodities.id')
            //             ->where('warehouse_storage_stacks.warehouse_id', $warehouseId);
            //     });
            ->leftJoin('warehouses_storages', function ($join) use ($warehouseId) {
                $join->on('warehouses_storages.commodity_id', '=', 'commodities.id')
                    ->where('warehouses_storages.warehouse_id', $warehouseId);
            });

        if ($barCode) {
            $commodityQuery->bySKU($barCode);
        }

        if ($chineseName) {
            $commodityQuery->where('declareChineseName', 'like', '%' . $chineseName . '%');
        }

        if ($englishName) {
            $commodityQuery->where('declareEnglishName', 'like', '%' . $englishName . '%');
        }

        if ($exportExcel) {
            $resources = $commodityQuery->get();
        } else {
            $resources = $commodityQuery->paginate(request('perPage', 20));
        }

        // 计算 need_count
        $need_counts = DB::select(
            "
select order_items.commodity_id,SUM(count) as need_count
from order_items
     left join outbound_orders on order_items.orderable_id = outbound_orders.id
where outbound_orders.deleted_at IS NULL
    and order_items.orderable_type = 'App\OutboundOrder'
    and outbound_orders.user_id = {$userId}
    and outbound_orders.state = 'waiting_for_sort'
    and outbound_orders.warehouse_id = {$warehouseId}
group by order_items.commodity_id;
        ");
        $need_counts = array_column($need_counts, 'need_count', "commodity_id");

        // 计算 shipping_count
        $shipping_counts = DB::select(
            "
select warehouse_entry_box_items.commodity_id,SUM(count) as shipping_count
from warehouse_entry_box_items
         left join warehouse_entry_boxes on warehouse_entry_boxes.id = warehouse_entry_box_items.box_id
         left join warehouse_entries on warehouse_entries.id = warehouse_entry_boxes.entry_id
where warehouse_entries.user_id = {$userId}
  and warehouse_entries.state = 'shipping'
  and warehouse_entries.deleted_at IS NULL
  and warehouse_entries.warehouse_id = {$warehouseId}
group by warehouse_entry_box_items.commodity_id;
        ");

        $shipping_counts = array_column($shipping_counts, 'shipping_count', "commodity_id");

        foreach ($resources as $item) {
            $item->need_count     = key_exists($item->id, $need_counts) ? $need_counts[$item->id] : 0;
            $item->shipping_count = key_exists($item->id, $shipping_counts) ? $shipping_counts[$item->id] : 0;
            $item->rack_count     = $item->rack_count ? $item->rack_count : 0;
            $item->stack_count    = $item->stack_count ? $item->stack_count : 0;
            $item->in_stock_count = $item->totalCountByWarehouse($warehouseId);
        }

        if ($exportExcel) {
            return (new WarehouseCommodityHomeWriter(
                ['resources' => $resources, 'warehouseId' => $warehouseId],
                Auth::user()->id . '库存列表.csv'
            ))->download();
        }

        return $this->response($resources);
    }
}
