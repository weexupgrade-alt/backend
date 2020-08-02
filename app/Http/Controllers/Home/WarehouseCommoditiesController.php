<?php

namespace App\Http\Controllers\Home;

use Illuminate\Http\Request;
use App\Commodity;
use App\Services\ExcelWriter\WarehouseCommodityHomeWriter;
use Auth;
use Excel;
use DB;

class WarehouseCommoditiesController extends BaseController
{
    public function index(Request $request)
    {
        $barCode = $request->input('barCode');
        $chineseName = $request->input('chineseName');
        $englishName = $request->input('englishName');
        $exportExcel = $request->input('exportExcel', false);
        $warehouseId = $request->input('warehouseId', Commodity::currentWarehouse());

        $commodityQuery = Commodity::with([
            'racks' => function ($query) use ($warehouseId) {
                $query->where('warehouse_id', $warehouseId);
            },
            'stacks' => function ($query) use ($warehouseId) {
                $query->where('warehouse_id', $warehouseId);
            },
        ])
            ->orderBy('commodities.id')
            ->select(DB::raw("*,
        (
            select COALESCE(SUM(count), 0) from order_items
            left join outbound_orders on order_items.orderable_id = outbound_orders.id and order_items.orderable_type = 'App\OutboundOrder'
            where order_items.commodity_id = commodities.id
            and outbound_orders.warehouse_id = " . $warehouseId . "
            and outbound_orders.state = 'waiting_for_sort'
            and outbound_orders.deleted_at IS NULL
            and order_items.orderable_type = 'App\OutboundOrder'
        ) as need_count,
        (
            select COALESCE(SUM(count), 0) from warehouse_entry_box_items
            left join warehouse_entry_boxes on warehouse_entry_boxes.id = warehouse_entry_box_items.box_id
            left join warehouse_entries on warehouse_entries.id = warehouse_entry_boxes.entry_id
            where warehouse_entry_box_items.commodity_id = commodities.id
            and warehouse_entries.state = 'shipping'
            and warehouse_entries.warehouse_id = " . $warehouseId . "
        ) as shipping_count,
        (COALESCE(warehouse_storage_stacks.count, 0) + COALESCE(warehouse_storage_rakes.count, 0)) as in_stock_count"))
            ->where('user_id', Auth::user()->id)
            ->leftJoin('warehouse_storage_rakes', function ($join) use ($warehouseId) {
                $join->on('warehouse_storage_rakes.commodity_id', '=', 'commodities.id')
                    ->where('warehouse_storage_rakes.warehouse_id', $warehouseId);
            })
            ->leftJoin('warehouse_storage_stacks', function ($join) use ($warehouseId) {
                $join->on('warehouse_storage_stacks.commodity_id', '=', 'commodities.id')
                    ->where('warehouse_storage_stacks.warehouse_id', $warehouseId);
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
            return (new WarehouseCommodityHomeWriter(
                ['resources' => $commodityQuery->get(), 'warehouseId' => $warehouseId],
                Auth::user()->id . '库存列表.csv'
            ))->download();
        }

        $resources = $commodityQuery->paginate(50)->makeVisible(['racks', 'stacks']);

        return $this->response($resources);
    }
}
