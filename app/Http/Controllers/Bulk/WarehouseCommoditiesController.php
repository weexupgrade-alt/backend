<?php

namespace App\Http\Controllers\Bulk;

use App\BulkCommodity;
use App\BulkStorageBoxItem;
use App\BulkWarehouseStorage;
use App\Commodity;
use App\Services\ExcelWriter\BulkWarehouseCommodityWriter;
use App\WarehousesStorageCommodity;
use Auth;
use DB;
use Illuminate\Http\Request;

class WarehouseCommoditiesController extends BaseController
{
    // 大宗库存查询
    public function index(Request $request)
    {
        $multiSkuOrBarCode = $request->input('multiSkuOrBarCode');
        $categoryId = $request->input('categoryId');
        $name = $request->input('name');
        $isEnabled = $request->input('isEnabled');
        $warehouseId = $request->input('warehouseId', BulkCommodity::currentWarehouse());
        $exportExcel = $request->input('exportExcel', false);
        $userId = Auth::user()->id;
        $commodityQuery = BulkCommodity::query()->where("bulk_commodities.user_id", $userId)
            ->join('bulk_commodity_warehouses', function ($join) use ($warehouseId) {
                $join->on('bulk_commodity_warehouses.commodity_id', '=', 'bulk_commodities.id')
                    ->where('bulk_commodity_warehouses.warehouse_id', $warehouseId);
            })
            ->select(
                "bulk_commodities.id",
                "bulk_commodities.SKU",
                "bulk_commodities.declareChineseName",
                "bulk_commodities.declareEnglishName",
                "bulk_commodities.barCode",
                "bulk_commodities.user_id",
                "bulk_commodity_warehouses.sorting_count"
            );

        $orderBy = $request->input('orderBy', 'id');
        $orderDir = $request->input('orderDir', 'asc');

        // 如果 order_by 在 ['in_stock_count', 'bulk_warehouse_entry', 'from_commodity', 'return_plan_entry'] 中，则按照对应库存数量排序
        if (in_array($orderBy, ['in_stock_count', 'bulk_warehouse_entry', 'from_commodity', 'return_plan_entry'])) {
            $commodityQuery = $commodityQuery->leftJoin('bulk_storage_box_items', function ($join) use ($orderBy, $warehouseId) {
                $whereSource = "";
                if ($orderBy != 'in_stock_count') {
                    $whereSource = "and bulk_warehouse_storages.source = '$orderBy'";
                }
                $whereRaw = "bulk_storage_box_items.box_id in (
                           select id from bulk_storage_boxes where container_id in (
                           select id from bulk_warehouse_storages where warehouse_id = $warehouseId $whereSource))";
                $join->on('bulk_storage_box_items.commodity_id', '=', 'bulk_commodities.id')
                    ->where("bulk_storage_box_items.deleted_at", null)
                    ->where("bulk_storage_box_items.mounted_count", ">", 0)
                    ->whereRaw($whereRaw);
            });
            $orderRaw = "sum(bulk_storage_box_items.mounted_count) $orderDir";
            $orderRaw .= $orderDir == "desc" ? " nulls last" : " nulls first"; # 正确处理 null 值的顺序
            $commodityQuery = $commodityQuery->groupBy(['bulk_commodities.id', 'bulk_commodity_warehouses.sorting_count'])
                ->orderByRaw($orderRaw)->orderBy('id');
        }

        if ($isEnabled == 'true') {
            $commodityQuery = $commodityQuery->where('state', 'enabled');
        } elseif ($isEnabled == 'false') {
            $commodityQuery = $commodityQuery->where('state', 'disabled');
        }

        if ($multiSkuOrBarCode) {
            $queryBarCode = explode(',', $multiSkuOrBarCode);
            if (count($queryBarCode) > 1) {
                // 多选
                $commodityQuery = $commodityQuery->bySKU($queryBarCode);
            } else {
                // 单选
                $qBarCode = array_pop($queryBarCode);
                $commodityQuery = $commodityQuery->bySKU($qBarCode);
            }
        }

        if ($categoryId) {
            $commodityQuery = $commodityQuery->where('category_id', $categoryId);
        }

        if ($name) {
            $commodityQuery = $commodityQuery->where(function ($query) use ($name) {
                $query->where('declareChineseName', 'like', '%' . $name . '%')
                      ->orWhere('declareEnglishName', 'like', '%' . $name . '%');
            })
            ->where('user_id', Auth::user()->id)
            ->orderBy('id');
        }

        $commodityQuery = $commodityQuery->orderBy('id');

        if ($exportExcel) {
            $resources = $commodityQuery->get();
        } else {
            $resources = $commodityQuery->paginate(request('perPage', 20));
        }

        // 汇总出在库总数、头程上架数、小包转存数、退仓数
        foreach ($resources as $info) {
            $sql = 'select a."source",sum(c.mounted_count) as total,c.commodity_id from bulk_warehouse_storages a
	 inner join bulk_storage_boxes b on a.id=b.container_id
	 inner join bulk_storage_box_items c on b.id=c.box_id
	 inner join bulk_warehouse_storages w on b.container_id=w.id
	 where b.deleted_at is null and commodity_id= ' . $info->id . ' and w.warehouse_id= ' . $warehouseId . '
	 GROUP BY a."source",c.commodity_id
	 ORDER BY c.commodity_id';
            $res = DB::select($sql);
            $du = array_column($res, 'total', "source");

            if (!array_key_exists('bulk_warehouse_entry', $du)) {
                $du['bulk_warehouse_entry'] = 0;
            }

            if (!array_key_exists('from_commodity', $du)) {
                $du['from_commodity'] = 0;
            }

            if (!array_key_exists('return_plan_entry', $du)) {
                $du['return_plan_entry'] = 0;
            }

            $info['in_stock_count'] = array_sum(array_column($res, 'total'));
            $info['in_stock_count_detail'] = $du;
        }

        if ($exportExcel) {
            return (new BulkWarehouseCommodityWriter(
                ['resources' => $resources, 'warehouseId' => $warehouseId],
                Auth::user()->id . '大宗库存列表.csv'
            ))->download();
        }

        return $this->response($resources);
    }

    /**
     * 大宗商品库存批次信息
     * @return \Illuminate\Http\JsonResponse
     * @author wuhuaji
     */
    public function batch($id, Request $request)
    {
        if (empty($id)) {
            return $this->response([], '商品ID必传', 400);
        }

        $warehouseId = $request->input('warehouseId', BulkCommodity::currentWarehouse());

        $resources = BulkStorageBoxItem::query()->where('commodity_id', $id)->where('mounted_count', '>', 0)
            // 根据关联到的 bulk_storage_boxes 及 bulk_warehouse_storages 表的 warehouse_id 来筛选
            ->whereHas('box', function ($query) use ($warehouseId) {
                $query->whereHas('container', function ($query) use ($warehouseId) {
                    $query->where('warehouse_id', $warehouseId);
                });
            })
            ->paginate(request('perPage', 20));

        foreach ($resources as $item) {
            // 计算库龄
            $item->storage_age = $item->putOnDays();
        }

        return $this->response($resources);
    }
}
