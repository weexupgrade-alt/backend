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
            return response()->json([
                'state' => 'error',
                'message' => '库位' . $newContainerId . '不存在'
            ]);
        }

        if (!$newContainer->empty()) {
            return response()->json([
                'state' => 'error',
                'message' => '库位' . $newContainerId . '不为空'
            ]);
        }

        $container = WarehouseStorageRake::where('container_id', $id)
            ->where("warehouse_id", $warehouseId)
            ->first();

        if (is_null($container->commodity_id)) {
            return response()->json([
                'state' => 'error',
                'message' => '库位' . $container->container_id . '为空'
            ]);
        }

        $commodity_id = $container->commodity_id;

        $newContainer->commodity_id = $commodity_id;
        $newContainer->count = $container->count;
        $newContainer->save();

        $container->commodity_id = null;
        $container->count = 0;
        $container->save();

        return response()->json([
            'state' => 'ok'
        ]);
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

        $commodityQuery = Commodity::with(['rack', 'stack'])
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
            "))->whereHas('warehouses', function ($q) use ($warehouseId) {
                $q->where('warehouse_id', $warehouseId);
            })->where(function ($query) use ($warehouseId) {
                $query->orWhereHas('rack', function ($query) use ($warehouseId) {
                    $query->where('warehouse_storage_rakes.warehouse_id', $warehouseId);
                })->orWhereHas('stack', function ($query) use ($warehouseId) {
                    $query->where('warehouse_storage_stacks.warehouse_id', $warehouseId);
                });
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
            $commodityQuery->whereHas('rack', function ($query) use ($containerId) {
                return $query->where('warehouse_storage_rakes.container_id', $containerId);
            });
        }

        $resources  = $commodityQuery->get();

        if ($exportExcel) {
            return (new WarehouseCommodityWriter(
                ['resources' => $resources, 'warehouseId' => $warehouseId],
                '仓库库存列表.csv'
            ))->download();
        }

        //盘点用
        if ($request->ajax()) {
            return response()->json($resources);
        } else {
            $resources = $commodityQuery->paginate(50);
            return view('admin.warehouse-commodities.index', compact(
                'resources',
                'barCode',
                'userId',
                'storageArea',
                'search',
                'warehouseId'
            ));
        }
    }
}
