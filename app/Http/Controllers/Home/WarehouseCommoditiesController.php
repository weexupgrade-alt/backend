<?php

namespace App\Http\Controllers\Home;

use App\Commodity;
use App\Exceptions\LogicException;
use App\Services\ExcelWriter\WarehouseCommodityHomeWriter;
use App\WarehousesStorageCommodity;
use Auth;
use DB;
use Illuminate\Http\Request;

class WarehouseCommoditiesController extends BaseController
{
    /**
     * Client获取仓库列表接口
     * @author taiguangyin
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function index(Request $request){
        $barCode     = $request->input('barCode');
        $isEnabled   = $request->input('isEnabled');
        $exportExcel = $request->input('exportExcel', false);
        $chineseName = $request->input('chineseName');
        $englishName = $request->input('englishName');
        $warehouseId = $request->input('warehouseId',Commodity::currentWarehouse());
        $perPage     = $request->input('perPage',20);
        $page        = $request->input('page',1);
        $orderBy   = $request->input('orderBy',"created_at");
        $orderDir   = $request->input('orderDir',"desc");

        $userId = Auth::user()->id;

        $viewSql = "(
        SELECT warehouse_id,commodity_id,sum(mounted_count) AS total FROM warehouses_storage_commodities where deleted_at is null and user_id={$userId} GROUP BY warehouse_id, commodity_id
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
                  	select distinct commodity_id from warehouses_storage_commodities where user_id={$userId} and warehouse_id={$warehouseId}
                  )
                group by warehouse_entry_box_items.commodity_id,warehouse_entries.warehouse_id
        ) as a";

        $baseSql  = "SELECT a.warehouse_id,a.total as in_stock_count,b.created_at,b.id,b.\"SKU\",b.weight,b.\"barCode\",b.\"declareEnglishName\",b.\"declareChineseName\",b.state FROM commodities b "
            . " left join ". $viewSql ." on a.commodity_id=b.id where b.deleted_at is null";
        $totalSql = "SELECT count(*) as total FROM commodities b left join ".$viewSql." on a.commodity_id=b.id where b.deleted_at is null and b.user_id=" . $userId;

        if ($barCode) {
            $baseSql  .= " and (b.\"SKU\" like '%" . $barCode . "%' or b.\"barCode\" like '%" . $barCode . "%')";
            $totalSql .= " and (b.\"SKU\" like '%" . $barCode . "%' or b.\"barCode\" like '%" . $barCode . "%')";
        }

        if ($warehouseId) {
            $baseSql .= " and a.warehouse_id=" . $warehouseId ;
            $totalSql .= " and a.warehouse_id=" . $warehouseId ;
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

            $baseSql .= " and b.state='" . $state . "'";
            $totalSql .= " and b.state='" . $state . "'" ;
        }

        if($orderBy == 'in_stock_count'){
            if($orderDir == 'desc'){
                $baseSql .= " order by a.total desc";
            }else{
                $baseSql .= " order by a.total";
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
                and outbound_orders.state != 'draft' and outbound_orders.state != 'finished'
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
        }

        if ($exportExcel) {
            return (new WarehouseCommodityHomeWriter(
                ['resources' => $result, 'warehouseId' => $warehouseId],
                Auth::user()->id . '库存列表.csv'
            ))->download();
        }

        return $this->response(["data" => ["data" => $result,"total" => $total]]);
    }

    /**
     * 获取商品库存批次信息
     * @author taiguangyin
     * @return \Illuminate\Http\JsonResponse
     */
    public function batch($id,Request $request)
    {
        if(empty($id)){
            return $this->response([], '商品ID必传', 400);
        }

        $warehouseId = $request->input('warehouseId', Commodity::currentWarehouse());
        $userId = Auth::user()->id;

        $resources = WarehousesStorageCommodity::query()
            ->where('commodity_id', $id)
            ->where('user_id',$userId)
            ->where('warehouse_id',$warehouseId)
            ->paginate(request('perPage', 20));

        foreach ($resources as $item) {
            // 计算库龄
            $item->storage_age =  $item->putOnDays();
        }

        return $this->response($resources);
    }
}
