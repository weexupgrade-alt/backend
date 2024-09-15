<?php

namespace App\Http\Controllers\Api\V1;

use App\Commodity;
use App\CommodityWarehouse;
use App\User;
use App\WarehousesStorage;
use App\WarehousesStorageCommodity;
use Auth;

class CommoditiesController extends ApiController
{
    public function index()
    {
        $barCode = request('barCode');
        $SKU = request('SKU');
        $name = request('name');

        $erpName = request('erp_name');

        if (!$erpName) {
            return response()->json(['message' => 'ERP名称必须填写'], 400);
        }

        if (!User::isERPSupported($erpName)) {
            return response()->json(['message' => '不支持的ERP, 请联系客服'], 400);
        }

        $commoditiesQuery = Commodity::where('user_id', Auth::user()->id)->orderBy('id');

        if ($barCode) {
            $commoditiesQuery = $commoditiesQuery->where('barCode', $barCode);
        }

        if ($SKU) {
            $commoditiesQuery = $commoditiesQuery->where('SKU', $SKU);
        }

        if ($name) {
            $commoditiesQuery = $commoditiesQuery->where(function ($query) use ($name) {
                $query->where('declareChineseName', $name)
                    ->orWhere('declareEnglishName', $name);
            });
        }

        $commodities = $commoditiesQuery->paginate(request('limit'));
        $data = $commodities->makeHidden(['warehouse_id']);
        $commodities->data = $data;

        return response()->json($commodities);
    }

    public function show($key)
    {
        $erpName = request('erp_name');

        if (!$erpName) {
            return response()->json(['message' => 'ERP名称必须填写'], 400);
        }

        if (!User::isERPSupported($erpName)) {
            return response()->json(['message' => '不支持的ERP, 请联系客服'], 400);
        }

        $commodity = Commodity::where('user_id', Auth::user()->id)
            ->where(function ($query) use ($key) {
                $query->where('barCode', $key)
                    ->orWhere('SKU', $key);
            })->first();

        if ($commodity) {
            return response()->json($commodity->makeHidden(['warehouse_id']));
        } else {
            return response()->json(['message' => 'data not found.'], 404);
        }
    }

    public function stockInfoList()
    {
        $warehouseId = request('warehouse_id');

        $erpName = request('erp_name');

        if (!$erpName) {
            return response()->json(['message' => 'ERP名称必须填写'], 400);
        }

        if (!User::isERPSupported($erpName)) {
            return response()->json(['message' => '不支持的ERP, 请联系客服'], 400);
        }

        $query = CommodityWarehouse::select(['commodity_id', 'total_mounted_count', 'warehouse_id', 'sorting_count'])
            ->whereHas('commodity', function ($q) {
                $q->where('user_id', Auth::user()->id);
            })
            ->orderBy('commodity_id', 'asc');

        if ($warehouseId) {
            $query = $query->where('warehouse_id', $warehouseId);
        }

        $commodities = $query->paginate(request('limit', 50));

        if (!$commodities) {
            return response()->json(['message' => 'data not found.'], 404);
        }

        $totalCount = $this->getTotalCount($commodities);
        //批量获取产品的分拣占用数量
        $stocks = WarehousesStorage::getCountGroupByType(array_column($commodities->toArray(), 'commodity_id'), $warehouseId);

        $commodityList = [];
        foreach ($commodities->items() as $key => $commodity) {
            $commodityList[$key]['id'] = $commodity->commodity_id;
            $commodityList[$key]['warehouse_id'] = $commodity->warehouse_id;
            $commodityList[$key]['SKU'] = $commodity->commodity->SKU;
            $commodityList[$key]['totalCount'] = $totalCount[$commodity->commodity_id][$commodity->warehouse_id];
            //大宗比小包多返回了此字段：可用库存字段。所以统一在这里也兼容加上此字段。@todo @whj-notice 还需要确认是否符合全部场景
            $commodityList[$key]['availableCount'] = max(0, $commodityList[$key]['totalCount'] - ($stocks[$commodity->commodity_id]['sorting_count'] ?? 0));
        }

        $commodities = $commodities->toArray();
        $commodities['data'] = $commodityList;

        return response()->json($commodities);
    }

    public function stockInfo($key)
    {
        $warehouseId = request('warehouse_id');

        $erpName = request('erp_name');

        if (!$erpName) {
            return response()->json(['message' => 'ERP名称必须填写'], 400);
        }

        if (!User::isERPSupported($erpName)) {
            return response()->json(['message' => '不支持的ERP, 请联系客服'], 400);
        }

        $query = CommodityWarehouse::select(['commodity_id', 'total_mounted_count', 'warehouse_id', 'sorting_count'])
            ->whereHas('commodity', function ($q) use ($key) {
                $q->where('user_id', Auth::user()->id)
                    ->where(function ($query) use ($key) {
                        $query->where('barCode', 'like', "%$key%")
                            ->orWhere('SKU', 'like', "%$key%");
                    });
            });

        if ($warehouseId) {
            $query = $query->where('warehouse_id', $warehouseId);
        }

        $commodities = $query->get();

        if (!$commodities) {
            return response()->json(['message' => 'data not found.'], 404);
        }

        $totalCount = $this->getTotalCount($commodities);
        //批量获取产品的分拣占用数量
        $stocks = WarehousesStorage::getCountGroupByType(array_column($commodities->toArray(), 'commodity_id'), $warehouseId);

        $commodityList = [];
        foreach ($commodities as $key => $commodity) {
            $commodityList[$key]['id'] = $commodity->commodity_id;
            $commodityList[$key]['warehouse_id'] = $commodity->warehouse_id;
            $commodityList[$key]['SKU'] = $commodity->commodity->SKU;
            $commodityList[$key]['totalCount'] = $totalCount[$commodity->commodity_id][$commodity->warehouse_id];
            //大宗比小包多返回了此字段：可用库存字段。所以统一在这里也兼容加上此字段。@todo @whj-notice 还需要确认是否符合全部场景
            $commodityList[$key]['availableCount'] = max(0, $commodityList[$key]['totalCount'] - ($stocks[$commodity->commodity_id]['sorting_count'] ?? 0));
        }

        return response()->json($commodityList);
    }


    public function getTotalCount($commodityWarehouses)
    {
        $result = [];
        if ($commodityWarehouses->count() == 0) {
            return $result;
        }
        $warehouse_ids = $commodityWarehouses->unique('warehouse_id')->pluck('warehouse_id');
        $commodity_ids = $commodityWarehouses->pluck("commodity_id");

        // sorting_count 即为当前占用数量
        $usages = $commodityWarehouses->mapWithKeys(function ($item) {
            return [$item->commodity_id . "_" . $item->warehouse_id => $item->sorting_count];
        });

        $storage_batch = WarehousesStorageCommodity::whereIn('commodity_id', $commodity_ids)
            ->where('mounted_count', '>', 0)
            ->get();

        $storage = []; //库存，按 商品id_仓库id 作为 key
        foreach ($storage_batch as $batch) {
            if (isset($storage[$batch->commodity_id . "_" . $batch->warehouse_id])) {
                $storage[$batch->commodity_id . "_" . $batch->warehouse_id] += $batch->mounted_count;
            } else {
                $storage[$batch->commodity_id . "_" . $batch->warehouse_id] = $batch->mounted_count;
            }
        }

        foreach ($commodity_ids as $commodity_id) {
            foreach ($warehouse_ids as $warehouse_id) {
                $key = $commodity_id . "_" . $warehouse_id;
                $storage_count = isset($storage[$key]) && $storage[$key] > 0 ? $storage[$key] : 0;
                $usage_count = isset($usages[$key]) && $usages[$key] > 0 ? $usages[$key] : 0;
                $stockCount = $storage_count - $usage_count < 0 ? 0 : $storage_count - $usage_count;
                $result[$commodity_id][$warehouse_id] = $stockCount;
            }
        }
        return $result;
    }
}
