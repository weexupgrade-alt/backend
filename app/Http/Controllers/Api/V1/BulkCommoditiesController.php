<?php

namespace App\Http\Controllers\Api\V1;

use App\BulkOutboundOrder;
use Auth;
use App\BulkCommodity;
use App\BulkCommodityWarehouse;
use App\Exceptions\LogicException;
use App\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;

class BulkCommoditiesController extends ApiController
{
    public function index(Request $request)
    {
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

        $commoditiesQuery = BulkCommodity::where('user_id', Auth::user()->id)->orderBy('id');

        if ($barCode) {
            $commoditiesQuery = $commoditiesQuery->where('barCode', $barCode);
        }

        if ($SKU) {
            $commoditiesQuery = $commoditiesQuery->where('SKU', $SKU);
        }

        if ($name) {
            $commoditiesQuery = $commoditiesQuery->where('declareChineseName', 'like', '%' . $name . '%')->orWhere('declareEnglishName', 'like', '%' . $name . '%');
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

        $commodity = BulkCommodity::where('user_id', Auth::user()->id)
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
        $warehouseId = $request->input('warehouse_id');
        $erpName = $request->input('erp_name');

        if (!$erpName) {
            return response()->json(['message' => 'ERP名称必须填写'], 400);
        }

        if (!User::isERPSupported($erpName)) {
            return response()->json(['message' => '不支持的ERP, 请联系客服'], 400);
        }

        $query = BulkCommodityWarehouse::select(['id', 'commodity_id', 'total_mounted_count', 'warehouse_id'])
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

        $commoditiesShipStock = (new BulkOutboundOrder)->setTable('bo')->from('bulk_outbound_orders as bo')
            ->leftJoin('bulk_outbound_order_deliveries as d', 'd.order_id', '=', 'bo.id')
            ->leftJoin('bulk_outbound_order_delivery_items as i', 'i.delivery_id', '=', 'd.id')
            ->where('bo.user_id', Auth::user()->id)
            ->where('bo.state', 'waiting_for_ship')
            ->whereIn('i.commodity_id', array_column($commodities->toArray()['data'], 'commodity_id'))
            ->groupBy('i.commodity_id', 'bo.warehouse_id')
            ->selectRaw('sum(i.count) stock, i.commodity_id  commodity_id,bo.warehouse_id')
            ->get();
        $stocks = [];
        foreach ($commoditiesShipStock as $val) {
            $stocks[$val['warehouse_id']][$val['commodity_id']] = $val['stock'];
        }
        // $commoditiesShipStock = array_column($commoditiesShipStock->toArray(), 'stock', 'commodity_id');
        $commodityList = [];
        foreach ($commodities->items() as $key => $commodity) {
            $commodityList[$key]['id'] = $commodity->commodity_id;
            $commodityList[$key]['sid'] = $commodity->id;
            $commodityList[$key]['warehouse_id'] = $commodity->warehouse_id;
            $commodityList[$key]['SKU'] = $commodity->commodity->SKU;
            $commodityList[$key]['totalCount'] = $commodity->total_mounted_count;
            $commodityList[$key]['availableCount'] = max(0, $commodity->total_mounted_count - ($stocks[$commodity->warehouse_id][$commodity->commodity_id] ?? 0));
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

        $query = BulkCommodityWarehouse::select(['commodity_id', 'total_mounted_count', 'warehouse_id'])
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
        $commoditiesShipStock = (new BulkOutboundOrder)->setTable('bo')->from('bulk_outbound_orders as bo')
            ->leftJoin('bulk_outbound_order_deliveries as d', 'd.order_id', '=', 'bo.id')
            ->leftJoin('bulk_outbound_order_delivery_items as i', 'i.delivery_id', '=', 'd.id')
            ->where('bo.user_id', Auth::user()->id)
            ->where('bo.state', 'waiting_for_ship')
            ->whereIn('i.commodity_id', array_column($commodities->toArray(), 'commodity_id'))
            ->groupBy('i.commodity_id', 'bo.warehouse_id')
            ->selectRaw('sum(i.count) stock, i.commodity_id  commodity_id,bo.warehouse_id')
            ->get();
        $stocks = [];
        foreach ($commoditiesShipStock as $val) {
            $stocks[$val['warehouse_id']][$val['commodity_id']] = $val['stock'];
        }
        $commodityList = [];
        foreach ($commodities as $key => $commodity) {
            $commodityList[$key]['id'] = $commodity->commodity_id;
            $commodityList[$key]['warehouse_id'] = $commodity->warehouse_id;
            $commodityList[$key]['SKU'] = $commodity->commodity->SKU;
            $commodityList[$key]['totalCount'] = $commodity->total_mounted_count;
            $commodityList[$key]['availableCount'] = max(0, $commodity->total_mounted_count - ($stocks[$commodity->warehouse_id][$commodity->commodity_id] ?? 0));
        }

        return response()->json($commodityList);
    }

    public function stockInfoListV2(Request $request)
    {
        $warehouseId = $request->input('warehouse_id');
        $erpName = $request->input('erp_name');

        if (!$erpName) {
            return response()->json(['message' => 'ERP名称必须填写'], 400);
        }

        if (!User::isERPSupported($erpName)) {
            return response()->json(['message' => '不支持的ERP, 请联系客服'], 400);
        }

        $query = BulkCommodityWarehouse::select(['id', 'commodity_id', 'total_mounted_count', 'warehouse_id'])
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
        $commoditiesShipStock = (new BulkOutboundOrder)->setTable('bo')->from('bulk_outbound_orders as bo')
            ->leftJoin('bulk_outbound_order_deliveries as d', 'd.order_id', '=', 'bo.id')
            ->leftJoin('bulk_outbound_order_delivery_items as i', 'i.delivery_id', '=', 'd.id')
            ->where('bo.user_id', Auth::user()->id)
            ->where('bo.state', 'waiting_for_ship')
            ->whereIn('i.commodity_id', array_column($commodities->toArray()['data'], 'commodity_id'))
            ->groupBy('i.commodity_id')
            ->selectRaw('sum(i.count) stock, i.commodity_id  commodity_id')
            ->get();
        $commoditiesShipStock = array_column($commoditiesShipStock->toArray(), 'stock', 'commodity_id');
        $commodityList = [];
        foreach ($commodities->items() as $key => $commodity) {
            $commodityList[$key]['id'] = $commodity->commodity_id;
            $commodityList[$key]['sid'] = $commodity->id;
            $commodityList[$key]['warehouse_id'] = $commodity->warehouse_id;
            $commodityList[$key]['SKU'] = $commodity->commodity->SKU;
            $commodityList[$key]['totalCount'] = $commodity->total_mounted_count;
            $commodityList[$key]['availableCount'] = max(0, $commodity->total_mounted_count - ($commoditiesShipStock[$commodity->commodity_id] ?? 0));
        }

        $commodities = $commodities->toArray();
        $commodities['data'] = $commodityList;

        return response()->json($commodities);
    }
}
