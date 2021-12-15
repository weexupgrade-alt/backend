<?php

namespace App\Http\Controllers\Admin;

use App\Commodity;
use App\Services\ExcelWriter\WarehouseCommodityWriter;
use App\WarehouseStorageRake;
use DB;
use Illuminate\Http\Request;

class WarehouseCommoditiesController extends BaseController
{
    // 转移库存
    public function transfer($id, Request $request)
    {
        $newContainerId = $request->input('containerId');
        $warehouseId = $request->input('warehouseId', Commodity::currentWarehouse());

        $newContainer = WarehouseStorageRake::where('container_id', $newContainerId)
            ->where("warehouse_id", $warehouseId)
            ->first();

        if (is_null($newContainer)) {
            return $this->response([], '库位' . $newContainerId . '不存在', 422);
        }

        if (!$newContainer->empty()) {
            return $this->response([], '库位' . $newContainerId . '不为空', 422);
        }

        $container = WarehouseStorageRake::where('container_id', $id)
            ->where("warehouse_id", $warehouseId)
            ->first();

        if (is_null($container->commodity_id)) {
            return $this->response([], '库位' . $container->container_id . '为空', 422);
        }

        $commodityId = $container->commodity_id;

        $newContainer->commodity_id = $commodityId;
        $newContainer->count = $container->count;
        $newContainer->save();

        $container->commodity_id = null;
        $container->count = 0;
        $container->save();

        return $this->response();
    }

    public function index(Request $request)
    {
        $barCode     = $request->input('barCode');
        $userId      = $request->input('userId');
        $chineseName = $request->input('chineseName');
        $englishName = $request->input('englishName');
        $SKU         = $request->input('SKU');
        $exportExcel = $request->input('exportExcel', false);
        $warehouseId = $request->input('warehouseId', Commodity::currentWarehouse());

        $search      = $request->input('search');
        $containerId = isset($search['containerId']) ? $search['containerId'] : null;

        $commodityQuery = Commodity::query()
            ->select(
                [
                    "commodities.*",
                    // "warehouse_storage_rakes.container_id as rack_container_id",
                    // "warehouse_storage_rakes.count as rack_count",
                    // "warehouse_storage_stacks.container_id as stack_container_id",
                    // "warehouse_storage_stacks.count as stack_count",
                    "warehouses_storages.container_id",
                    "commodity_warehouses.sorting_count as sorting_count"
                ]
            )
            ->orderBy('commodities.id')
            // ->leftJoin('warehouse_storage_rakes', function ($join) use ($warehouseId) {
            //     $join->on('warehouse_storage_rakes.commodity_id', '=', 'commodities.id')
            //         ->where('warehouse_storage_rakes.warehouse_id', $warehouseId);
            // })
            // ->leftJoin('warehouse_storage_stacks', function ($join) use ($warehouseId) {
            //     $join->on('warehouse_storage_stacks.commodity_id', '=', 'commodities.id')
            //         ->where('warehouse_storage_stacks.warehouse_id', $warehouseId);
            // })
            ->leftJoin('warehouses_storages', function ($join) use ($warehouseId) {
                $join->on('warehouses_storages.commodity_id', '=', 'commodities.id')
                    ->where('warehouses_storages.warehouse_id', $warehouseId);
            })
            // ->leftJoin('warehouse_storage_stacks', function ($join) use ($warehouseId) {
            //     $join->on('warehouse_storage_stacks.commodity_id', '=', 'commodities.id')
            //         ->where('warehouse_storage_stacks.warehouse_id', $warehouseId);
            // })
            ->leftJoin('commodity_warehouses', function ($join) use ($warehouseId) {
                $join->on('commodity_warehouses.commodity_id', '=', 'commodities.id')
                    ->where('commodity_warehouses.warehouse_id', $warehouseId);
            });

        if ($barCode) {
            $commodityQuery->bySKU($barCode);
        }

        if ($userId) {
            $commodityQuery->where('user_id', $userId);
        }

        if ($SKU) {
            $commodityQuery->where('SKU', $SKU);
        }

        if ($chineseName) {
            $commodityQuery->where('declareChineseName', 'like', '%' . $chineseName . '%');
        }

        if ($englishName) {
            $commodityQuery->where('declareEnglishName', 'like', '%' . $englishName . '%');
        }

        if ($containerId) {
            $commodityQuery->whereHas('warehouseStorage', function ($query) use ($containerId) {
                return $query->where('warehouses_storages.container_id', $containerId);
            });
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
    and outbound_orders.state = 'waiting_for_sort'
    and outbound_orders.warehouse_id = {$warehouseId}
group by order_items.commodity_id;
"
        );
        $need_counts = array_column($need_counts, 'need_count', "commodity_id");

        // 计算 shipping_count
        $shipping_counts = DB::select(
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
            $item->in_stock_count = $item->totalCountByWarehouse($warehouseId, $containerId);
        }

        if ($exportExcel) {
            return (new WarehouseCommodityWriter(
                ['resources' => $resources, 'warehouseId' => $warehouseId],
                '仓库库存列表.csv'
            ))->download();
        }

        return $this->response($resources);
    }


}
