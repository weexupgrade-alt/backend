<?php

namespace App\Http\Controllers\Home;

use App\Commodity;
use App\Services\ExcelWriter\WarehouseCommodityHomeWriter;
use Auth;
use DB;
use Illuminate\Http\Request;

class WarehouseCommoditiesController extends BaseController
{
    public function indexBakup(Request $request)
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
                    "warehouses_storages.container_id",
                ]
            )
            ->where('commodities.user_id', $userId)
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

    /**
     * Client获取仓库列表接口
     * @author taiguangyin
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function index(Request $request){
        $barCode     = $request->input('barCode');
        $isEnabled = $request->input('isEnabled');
        $exportExcel = $request->input('exportExcel', false);
        $chineseName = $request->input('chineseName');
        $englishName = $request->input('englishName');
        $warehouseId = $request->input('warehouseId', Commodity::currentWarehouse());
        $perPage     = $request->input('perPage',20);
        $page        = $request->input('page',1);
        $orderBy   = $request->input('orderBy',"created_at");
        $orderDir   = $request->input('orderDir',"desc");

        $userId = Auth::user()->id;

        $viewSql = "(SELECT warehouse_id,commodity_id,sum(mounted_count) AS total FROM warehouses_storage_commodities GROUP BY warehouse_id, commodity_id ) as a";

        $baseSql  = "SELECT a.warehouse_id,a.total as in_stock_count,d.put_on_at,b.created_at,b.\"id\",b.\"SKU\",b.\"weight\",b.\"barCode\",b.\"declareEnglishName\",b.\"declareChineseName\",b.\"state\" FROM " . $viewSql
            . " inner join warehouses_storage_commodities d on  a.commodity_id=d.commodity_id and d.warehouse_id=a.warehouse_id"
            . " inner join commodities b on a.commodity_id=b.id where b.user_id=" . $userId;
        $totalSql = "SELECT count(*) as total FROM " . $viewSql . " inner join commodities b on a.commodity_id=b.id where user_id=" . $userId;
        if ($barCode) {
            $baseSql  .= " and (b.\"SKU\" like '%" . $barCode . "%' or b.\"barCode\" like '%" . $barCode . "%')";
            $totalSql .= " and (b.\"SKU\" like '%" . $barCode . "%' or b.\"barCode\" like '%" . $barCode . "%')";
        }

        if ($warehouseId) {
            $baseSql .= " and a.\"warehouse_id\"=" . $warehouseId ;
            $totalSql .= " and a.\"warehouse_id\"=" . $warehouseId ;
        }

        if ($chineseName) {
            $baseSql .= " and a.\"declareChineseName\" like '%" . $chineseName ."%'" ;
        }

        if ($englishName) {
            $baseSql .= " and a.\"declareEnglishName\" like '%" . $englishName ."%'" ;
        }


        if($isEnabled){
            $state = "enabled";
            if($isEnabled != "true"){
                $state = "disabled";
            }

            $baseSql .= " and b.\"state\"='" . $state . "'";
            $totalSql .= " and b.\"state\"='" . $state . "'" ;
        }

        if($orderBy == 'in_stock_count'){
            if($orderDir == 'desc'){
                $baseSql .= " order by a.total desc";
            }else{
                $baseSql .= " order by a.total";
            }
        }else{
            if($orderDir == 'desc'){
                $baseSql .= " order by b.created_at desc";
            }else{
                $baseSql .= " order by b.created_at";
            }
        }

        if(!$exportExcel){
            $count = ($page - 1) * $perPage;
            $baseSql .= " limit " . $perPage . " OFFSET " . $count;
        }

        $result = DB::select($baseSql);
        $total = DB::select($totalSql);
        if($total){
            $total = $total[0]->total;
        }else{
            $total = 0;
        }

        // 计算 need_count
        $need_counts = DB::select(
            "select order_items.commodity_id,SUM(count) as need_count
            from order_items
                 left join outbound_orders on order_items.orderable_id = outbound_orders.id
            where outbound_orders.deleted_at IS NULL
                and order_items.orderable_type = 'App\OutboundOrder'
                and outbound_orders.user_id = {$userId}
                and outbound_orders.state = 'waiting_for_sort'
                and outbound_orders.warehouse_id = {$warehouseId}
            group by order_items.commodity_id;");
        $need_counts = array_column($need_counts, 'need_count', "commodity_id");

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
                group by warehouse_entry_box_items.commodity_id;");

        $shipping_counts = array_column($shipping_counts, 'shipping_count', "commodity_id");
        foreach ($result as $item) {
            $item->need_count     = key_exists($item->id, $need_counts) ? $need_counts[$item->id] : 0;
            $item->shipping_count = key_exists($item->id, $shipping_counts) ? $shipping_counts[$item->id] : 0;

            // 计算库龄
            $begin_date = strtotime($item->put_on_at);
            $end_date = time();
            $days = round(($end_date - $begin_date) / 3600 / 24);
            $item->storage_age = $days;
        }

        if ($exportExcel) {
            return (new WarehouseCommodityHomeWriter(
                ['resources' => $result, 'warehouseId' => $warehouseId],
                Auth::user()->id . '库存列表.csv'
            ))->download();
        }


        return $this->response(["data" => ["data" => $result,"total" => $total]]);
    }
}
