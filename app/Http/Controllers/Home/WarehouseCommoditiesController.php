<?php

namespace App\Http\Controllers\Home;

use App\Commodity;
use App\CommodityWarehouse;
use App\Http\Requests\Home\WarehouseCommoditiesController\BatchRequest;
use App\Http\Requests\Home\WarehouseCommoditiesController\IndexRequest;
use App\Services\ExcelWriter\WarehouseCommodityHomeWriter;
use App\Warehouse;
use App\WarehousesStorageCommodity;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class WarehouseCommoditiesController extends BaseController
{
    /**
     * Client获取仓库列表接口
     * @author taiguangyin
     * @param IndexRequest $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function index(IndexRequest $request)
    {
        $barCode     = $request->input('barCode');
        $isEnabled   = $request->input('isEnabled');
        $exportExcel = $request->input('exportExcel', false);
        $chineseName = $request->input('chineseName');
        $englishName = $request->input('englishName');
        $warehouseId = $request->input('warehouseId', Commodity::currentWarehouse());
        $perPage     = $request->input('perPage', 20);
        $page        = $request->input('page', 1);
        $orderBy   = $request->input('orderBy', "created_at");
        $orderDir   = $request->input('orderDir', "desc");

        $userId = \auth()->id();

        $baseSqlData = [];
        $totalSqlData = [];

        $viewSql = "(
        SELECT warehouse_id,commodity_id,sum(mounted_count) AS total FROM v2_warehouses_storage_box_commodities where deleted_at is null and user_id={$userId} GROUP BY warehouse_id, commodity_id
        union
        select warehouse_entries.warehouse_id,warehouse_entry_box_items.commodity_id,0
                from warehouse_entry_box_items
                         left join warehouse_entry_boxes on warehouse_entry_boxes.id = warehouse_entry_box_items.box_id
                         left join warehouse_entries on warehouse_entries.id = warehouse_entry_boxes.entry_id
                where warehouse_entries.user_id = {$userId}
                  and warehouse_entries.state = 'shipping'
                  and warehouse_entries.deleted_at IS NULL
                  and warehouse_entries.warehouse_id = {$warehouseId}
                  and warehouse_entry_box_items.commodity_id not in(
                  	select distinct commodity_id from v2_warehouses_storage_box_commodities where user_id={$userId} and warehouse_id={$warehouseId}
                  )
                group by warehouse_entry_box_items.commodity_id,warehouse_entries.warehouse_id
        ) as a";

        $baseSql  = "SELECT a.warehouse_id,a.total as in_stock_count,b.created_at,b.id,b.\"SKU\",b.weight,b.\"barCode\",b.\"declareEnglishName\",b.\"declareChineseName\",b.state FROM commodities b "
            . " left join " . $viewSql . " on a.commodity_id=b.id where b.deleted_at is null";
        $totalSql = "SELECT count(*) as total FROM commodities b left join " . $viewSql . " on a.commodity_id=b.id where b.deleted_at is null and b.user_id=" . $userId;

        if ($barCode) {
            $queryBarCodes = explode(',', $barCode);

            if (count($queryBarCodes) > 1) {
                // 在这里要拼接？， 有多少个数据就拼接多少？
                $tempSql = '(';
                foreach ($queryBarCodes as $value) {
                    $tempSql .= '?,';
                }
                $tempSql = rtrim($tempSql, ',');
                $tempSql .= ')';

                $baseSql .= " and (b.\"SKU\" in " . $tempSql . " or b.\"barCode\" in " . $tempSql . ")";
                foreach ($queryBarCodes as $item) {
                    $baseSqlData[] = $item;
                }
                foreach ($queryBarCodes as $item) {
                    $baseSqlData[] = $item;
                }

                $totalSql .= " and (b.\"SKU\" in " . $tempSql . " or b.\"barCode\" in " . $tempSql . ")";
                foreach ($queryBarCodes as $item) {
                    $totalSqlData[] = $item;
                }
                foreach ($queryBarCodes as $item) {
                    $totalSqlData[] = $item;
                }
            } else {
                $qBarCode = '%' . array_pop($queryBarCodes) . '%';
                $baseSql  .= " and (b.\"SKU\" like ? or b.\"barCode\" like ?)";
                $baseSqlData[] = $qBarCode;
                $baseSqlData[] = $qBarCode;

                $totalSql .= " and (b.\"SKU\" like ? or b.\"barCode\" like ?)";
                $totalSqlData[] = $qBarCode;
                $totalSqlData[] = $qBarCode;
            }
        }

        if ($warehouseId) {
            $baseSql .= " and a.warehouse_id=" . $warehouseId ;
            $totalSql .= " and a.warehouse_id=" . $warehouseId ;
        }

        if ($chineseName) {
            $baseSql .= " and a.\"declareChineseName\" ='{$chineseName}'" ;
        }

        if ($englishName) {
            $baseSql .= " and a.\"declareEnglishName\" ='{$englishName}'" ;
        }


        if ($isEnabled) {
            $state = "enabled";
            if ($isEnabled != "true") {
                $state = "disabled";
            }

            $baseSql .= " and b.state='" . $state . "'";
            $totalSql .= " and b.state='" . $state . "'" ;
        }

        if ($orderBy == 'in_stock_count') {
            if ($orderDir == 'desc') {
                $baseSql .= " order by a.total desc";
            } else {
                $baseSql .= " order by a.total";
            }
        }

        if (!$exportExcel) {
            $count = ($page - 1) * $perPage;
            $baseSql .= " limit " . $perPage . " OFFSET " . $count;
        }

        $result = DB::select($baseSql, $baseSqlData);
        $total = DB::select($totalSql, $totalSqlData);
        if ($total) {
            $total = $total[0]->total;
        } else {
            $total = 0;
        }

        // 计算 need_count, sorting_count 即为当前占用数量
        $need_counts = CommodityWarehouse::where('warehouse_id', $warehouseId)
            ->whereIn('commodity_id', array_column($result, 'id'))
            ->get()->mapWithKeys(function ($item) {
                return [$item->commodity_id => $item->sorting_count];
            })->toArray();

        // 计算 shipping_count
        $shipping_counts = DB::select(
            "select warehouse_entry_box_items.commodity_id,SUM(count) as shipping_count
                from warehouse_entry_box_items
                         left join warehouse_entry_boxes on warehouse_entry_boxes.id = warehouse_entry_box_items.box_id
                         left join warehouse_entries on warehouse_entries.id = warehouse_entry_boxes.entry_id
                where warehouse_entries.user_id = {$userId}
                  and warehouse_entries.state = 'shipping'
                  and warehouse_entries.deleted_at IS NULL
                  and warehouse_entries.warehouse_id = {$warehouseId}
                group by warehouse_entry_box_items.commodity_id;"
        );

        $shipping_counts = array_column($shipping_counts, 'shipping_count', "commodity_id");
        foreach ($result as $item) {
            $item->need_count     = key_exists($item->id, $need_counts) ? $need_counts[$item->id] : 0;
            $item->shipping_count = key_exists($item->id, $shipping_counts) ? $shipping_counts[$item->id] : 0;
        }

        if ($exportExcel) {
            /** @var Warehouse $warehouse */
            $warehouse = Warehouse::query()->find($warehouseId);
            return (new WarehouseCommodityHomeWriter(
                ['resources' => $result, 'warehouseId' => $warehouseId, 'warehouseCode' => $warehouse->code],
                \auth()->id() . '-库存列表.csv'
            ))->download();
        }

        return $this->response(["data" => ["data" => $result,"total" => $total]]);
    }

    /**
     * 获取商品库存批次信息
     * @author taiguangyin
     * @return \Illuminate\Http\JsonResponse
     */
    public function batch($id, BatchRequest $request)
    {
        if (empty($id)) {
            return $this->response([], '商品ID必传', 400);
        }

        $warehouseId = $request->input('warehouseId', Commodity::currentWarehouse());

        $resources = WarehousesStorageCommodity::query()
            ->where('commodity_id', $id)
            ->where('user_id', \auth()->id())
            ->where('warehouse_id', $warehouseId)
            ->paginate(request('perPage', 20));

        foreach ($resources as $item) {
            // 计算库龄
            $item->storage_age =  $item->putOnDays();
        }

        return $this->response($resources);
    }
}
