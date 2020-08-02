<?php

namespace App\Http\Controllers\Admin;

use App\Commodity;
use App\Exceptions\LogicException;
use App\Helper;
use App\WarehouseStorageRake;
use Illuminate\Http\Request;
use App\Http\Controllers\Controller;
use App\Services\ExcelWriter\WarehouseCommodityWriter;
use Excel;
use DB;

class WarehouseCommoditiesController extends BaseController
{
    // 转移库存
    public function transfer($id, Request $request)
    {
        $newContainerId = $request->input('containerId');
        $warehouseId = $request->input('warehouseId');

        $newContainer = WarehouseStorageRake::where('container_id', $newContainerId)
            ->where("warehouse_id", $warehouseId)
            ->first();

        if (is_null($newContainer)) {
            return $this->response([
                'state' => 'error',
            ], '库位' . $newContainerId . '不存在');
        }

        if (!$newContainer->empty()) {
            return $this->response([
                'state' => 'error',
            ], '库位' . $newContainerId . '不为空');
        }

        $container = WarehouseStorageRake::where('container_id', $id)
            ->where("warehouse_id", $warehouseId)
            ->first();

        if (is_null($container->commodity_id)) {
            return $this->response([
                'state' => 'error',
            ], '库位' . $container->container_id . '为空');
        }

        $commodity_id = $container->commodity_id;

        $newContainer->commodity_id = $commodity_id;
        $newContainer->count = $container->count;
        $newContainer->save();

        $container->commodity_id = null;
        $container->count = 0;
        $container->save();

        return $this->response();
    }

    public function index(Request $request)
    {
        $barCode = $request->input('barCode');
        $userId = $request->input('userId');
        $chineseName = $request->input('chineseName');
        $englishName = $request->input('englishName');
        $SKU = $request->input('SKU');
        $exportExcel = $request->input('exportExcel', false);
        $storageArea = $request->input('storageArea');
        $warehouseId = $request->input('warehouseId', Commodity::currentWarehouse());

        $search = $request->input('search');
        $containerId = isset($search['containerId']) ? $search['containerId'] : null;

        $commodityQuery = Commodity::with([
            'racks' => function ($query) use ($warehouseId) {
                $query->where('warehouse_id', $warehouseId);
            },
            'stacks' => function ($query) use ($warehouseId) {
                $query->where('warehouse_id', $warehouseId);
            },
        ])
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
            $commodityQuery->whereHas('racks', function ($query) use ($containerId) {
                return $query->where('warehouse_storage_rakes.container_id', $containerId);
            });
        }

        if ($exportExcel) {
            $resources  = $commodityQuery->get();

            return (new WarehouseCommodityWriter(
                ['resources' => $resources, 'warehouseId' => $warehouseId],
                '仓库库存列表.csv'
            ))->download();
        }

        $resources = $commodityQuery->paginate(50)->makeVisible(['racks', 'stacks']);

        return $this->response($resources);
    }
}
