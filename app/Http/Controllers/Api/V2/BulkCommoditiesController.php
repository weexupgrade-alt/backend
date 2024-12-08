<?php

namespace App\Http\Controllers\Api\V2;

use App\Commodity;
use App\BulkOutboundOrder;
use App\CommodityWarehouse;
use App\User;
use Auth;
use Illuminate\Http\Request;

/**
 * @deprecated  v2 接口的初衷应该不包含这个接口，是从v1直接复制过来了
 * 标记为废弃，如果没有没有用户调用到，则可以清理
 */
class BulkCommoditiesController extends ApiController
{
    public function index(Request $request)
    {
        \App\Helper::deprecatedLog('v2.BulkCommoditiesController.index');
        $barCode = $request->input('barCode');
        $SKU = $request->input('SKU');
        $name = $request->input('name');
        $erpName = $request->input('erp_name');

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
        \App\Helper::deprecatedLog('v2.BulkCommoditiesController.show');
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

    public function stockInfoList(Request $request)
    {
        \App\Helper::deprecatedLog('v2.BulkCommoditiesController.stockInfoList');
        $warehouseId = $request->input('warehouse_id');
        $erpName = $request->input('erp_name');

        if (!$erpName) {
            return response()->json(['message' => 'ERP名称必须填写'], 400);
        }

        if (!User::isERPSupported($erpName)) {
            return response()->json(['message' => '不支持的ERP, 请联系客服'], 400);
        }

        $query = CommodityWarehouse::select(['id', 'commodity_id', 'total_mounted_count', 'warehouse_id', 'sorting_count'])->with('commodity')
            ->whereHas('commodity', function ($q) {
                $q->where('user_id', Auth::user()->id);
            })
            ->orderBy('id', 'asc');

        if ($warehouseId) {
            $query = $query->where('warehouse_id', $warehouseId);
        }

        $commodities = $query->paginate(50);

        if (!$commodities) {
            return response()->json(['message' => 'data not found.'], 404);
        }

        $commodityList = [];
        foreach ($commodities->items() as $key => $commodity) {
            $commodityList[$key]['id'] = $commodity->commodity_id;
            $commodityList[$key]['sid'] = $commodity->id;
            $commodityList[$key]['warehouse_id'] = $commodity->warehouse_id;
            $commodityList[$key]['SKU'] = $commodity->commodity->SKU;
            list($availableCount, $totalCount,) = $commodity->commodity->getAvailableCount($commodity->warehouse_id);
            $commodityList[$key]['totalCount'] = $totalCount;
            $commodityList[$key]['availableCount'] = $availableCount;
        }

        $commodities = $commodities->toArray();
        $commodities['data'] = $commodityList;

        return response()->json($commodities);
    }

    public function stockInfo($key)
    {
        \App\Helper::deprecatedLog('v2.BulkCommoditiesController.stockInfo');
        $warehouseId = request('warehouse_id');
        $erpName = request('erp_name');

        if (!$erpName) {
            return response()->json(['message' => 'ERP名称必须填写'], 400);
        }

        if (!User::isERPSupported($erpName)) {
            return response()->json(['message' => '不支持的ERP, 请联系客服'], 400);
        }

        $query = CommodityWarehouse::select(['id', 'commodity_id', 'total_mounted_count', 'warehouse_id', 'sorting_count'])->with('commodity')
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
        $commodityList = [];
        foreach ($commodities as $key => $commodity) {
            $commodityList[$key]['id'] = $commodity->commodity_id;
            $commodityList[$key]['warehouse_id'] = $commodity->warehouse_id;
            $commodityList[$key]['SKU'] = $commodity->commodity->SKU;
            list($availableCount, $totalCount,) = $commodity->commodity->getAvailableCount($commodity->warehouse_id);
            $commodityList[$key]['totalCount'] = $totalCount;
            $commodityList[$key]['availableCount'] = $availableCount;
        }

        return response()->json($commodityList);
    }
}
