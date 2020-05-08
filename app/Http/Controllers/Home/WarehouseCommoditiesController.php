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
        $storageArea = $request->input('storageArea');
        $exportExcel = $request->input('exportExcel', false);
        $warehouseId = $request->input('warehouseId', Commodity::currentWarehouse());

        $commodityQuery = Commodity::with(['rack', 'stack'])
            ->orderBy('id')
            ->select(DB::raw("*,
                (
                    select sum(count) from order_items
                    left join outbound_orders on order_items.orderable_id = outbound_orders.id and order_items.orderable_type = 'App\OutboundOrder'
                    where order_items.commodity_id = commodities.id
                    and outbound_orders.warehouse_id = " . $warehouseId . "
                    and outbound_orders.state = 'waiting_for_sort'
                    and outbound_orders.deleted_at IS NULL
                    and order_items.orderable_type = 'App\OutboundOrder'
                ) as need_count
            "))
            ->where('user_id', Auth::user()->id)
            ->whereHas('warehouses', function ($q) use ($warehouseId) {
                $q->where('warehouse_id', $warehouseId);
            })->where(function ($query) use ($warehouseId) {
                $query->orWhereHas('rack', function ($query) use ($warehouseId) {
                    return $query->where('warehouse_storage_rakes.warehouse_id', $warehouseId);
                })->orWhereHas('stack', function ($query) use ($warehouseId) {
                    return $query->where('warehouse_storage_stacks.warehouse_id', $warehouseId);
                });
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

        $resources = $commodityQuery->get();

        return view('home.warehouse-commodities.index', compact(
            'resources',
            'barCode',
            'chineseName',
            'englishName',
            'storageArea',
            'warehouseId'
        ));
    }
}
