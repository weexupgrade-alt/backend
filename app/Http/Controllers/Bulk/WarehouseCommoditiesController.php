<?php

namespace App\Http\Controllers\Bulk;

use App\BulkCommodity;
use App\BulkStorageBoxItem;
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
        $barCode = $request->input('barCode');
        $categoryId = $request->input('categoryId');
        $name = $request->input('name');
        $isEnabled = $request->input('isEnabled');
        $warehouseId = $request->input('warehouseId', BulkCommodity::currentWarehouse());
        $exportExcel = $request->input('exportExcel', false);
        $userId      = Auth::user()->id;
        DB::enableQueryLog();// 开启日志支持
        $commodityQuery = BulkCommodity::query()->where("bulk_commodities.user_id",$userId)
            ->select("bulk_commodities.id","bulk_commodities.SKU","bulk_commodities.declareChineseName",
                "bulk_commodities.declareEnglishName","bulk_commodities.barCode","bulk_commodities.user_id");

        // 如果 order_by 为 in_stock_count , 则按照 BulkStorageBoxItem 的 sum('mounted_count') 来排序，
        // 但需要 根据关联到的 bulk_storage_boxes 及 bulk_warehouse_storages 表的 warehouse_id 来筛选
        $order_by = $request->input('order_by', 'id');
        $order = $request->input('order', 'desc');
        if ($order_by == 'in_stock_count') {


            $commodityQuery->leftJoin('bulk_storage_box_items', 'bulk_storage_box_items.commodity_id', '=', 'bulk_commodities.id')
                ->leftJoin('bulk_storage_boxes', 'bulk_storage_boxes.id', '=', 'bulk_storage_box_items.box_id')
                ->leftJoin('bulk_warehouse_storages', 'bulk_warehouse_storages.id', '=', 'bulk_storage_boxes.container_id')
                // warehouse_id 为传入的 warehouse_id 或者为空，则筛选出来
                ->where(function ($query) use ($warehouseId) {
                    $query->where('bulk_warehouse_storages.warehouse_id', $warehouseId)
                        ->orWhereNull('bulk_warehouse_storages.warehouse_id');
                })
                ->groupBy('bulk_commodities.id')
                ->orderByRaw('sum(bulk_storage_box_items.mounted_count) DESC NULLS LAST')->orderBy('id');
//            dd(DB::getQueryLog());// 输出执行的 SQL 日志
        }


        if ($isEnabled == 'true') {
            $commodityQuery = $commodityQuery->where('state', 'enabled');
        } else if ($isEnabled == 'false') {
            $commodityQuery = $commodityQuery->where('state', 'disabled');
        }

        if ($barCode) {
            $commodityQuery = $commodityQuery->bySKU($barCode);
        }

        if ($categoryId) {
            $commodityQuery = $commodityQuery->where('category_id', $categoryId);
        }

        if ($name) {
            $commodityQuery = $commodityQuery->where('declareChineseName', 'like', '%' . $name . '%')->orWhere('declareEnglishName', 'like', '%' . $name . '%')->where('user_id', Auth::user()->id)->orderBy('id');
        }

        if ($exportExcel) {
            $resources = $commodityQuery->get();
        } else {
            $resources =  $commodityQuery->paginate(request('perPage', 20));
        }

        \App\Helper::writeLog('sql', DB::getQueryLog());

        foreach ($resources as $info){
            $sql = 'select a."source",sum(c.mounted_count) as total,c.commodity_id from bulk_warehouse_storages a
	 inner join bulk_storage_boxes b on a.id=b.container_id
	 inner join bulk_storage_box_items c on b.id=c.box_id
	 inner join bulk_warehouse_storages w on b.container_id=w.id
	 where b.deleted_at is null and commodity_id= ' . $info->id .' and w.warehouse_id= '. $warehouseId .'
	 GROUP BY a."source",c.commodity_id
	 ORDER BY c.commodity_id';
            $res = DB::select($sql);
            $du = array_column($res, 'total',"source");

            if(!array_key_exists('bulk_warehouse_entry',$du)){
                $du['bulk_warehouse_entry'] = 0;
            }

            if(!array_key_exists('from_commodity',$du)){
                $du['from_commodity'] = 0;
            }

            if(!array_key_exists('return_plan_entry',$du)){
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
     * @author wuhuaji
     * @return \Illuminate\Http\JsonResponse
     */
    public function batch($id,Request $request)
    {
        if(empty($id)){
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
            $item->storage_age =  $item->putOnDays();
        }

        return $this->response($resources);
    }
}
