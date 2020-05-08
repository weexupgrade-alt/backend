<?php

namespace App\Http\Controllers\Api\V1;

use Auth;
use App\Commodity;
use App\CommodityWarehouse;
use App\Exceptions\LogicException;
use App\OutboundOrder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;

class CommoditiesController extends ApiController
{
    /*
     * 获取产品列表
     * path: /api/v1/commodities
     */
    public function index()
    {
        $barCode = request('barCode');
        $SKU = request('SKU');
        $name = request('name');

        $commoditiesQuery = Commodity::where('user_id', Auth::user()->id)->orderBy('id');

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

    /*
     * 根据 ID 获取产品详情
     * path: /api/v1/commodities/:key
     */
    public function show($key)
    {
        $commodity = Commodity::where('user_id', Auth::user()->id)
            ->where(function ($query) use ($key) {
                $query->where('barCode', $key)
                    ->orWhere('SKU', $key);
            })->first()->makeHidden(['warehouse_id']);

        if ($commodity) {
            return response()->json($commodity);
        } else {
            return response()->json(['message' => 'data not found.'], 404);
        }
    }

    public function stockInfoList()
    {
        $warehouseId = request('warehouse_id');

        $query = CommodityWarehouse::select(['commodity_id', 'warehouse_id'])
            ->whereHas('commodity', function ($q) {
                $q->where('user_id', Auth::user()->id);
            })
            ->orderBy('commodity_id', 'asc');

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
            $commodityList[$key]['warehouse_id'] = $commodity->warehouse_id;
            $commodityList[$key]['SKU'] = $commodity->commodity->SKU;
            $commodityList[$key]['totalCount'] = Redis::hget(
                CommodityWarehouse::CACHE_STOCK_COUNT_NAME . '-' . $commodity->warehouse_id,
                $commodity->commodity_id
            );
        }

        $commodities = $commodities->toArray();
        $commodities['data'] = $commodityList;

        return response()->json($commodities);
    }

    /*
     * 根据 barCode或SKU 获取产品库存信息
     * path: /api/v1/commodities/:key/stockInfo
     */
    public function stockInfo($key)
    {
        $warehouseId = request('warehouse_id');

        $query = CommodityWarehouse::select(['commodity_id', 'warehouse_id'])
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
            $commodityList[$key]['totalCount'] = Redis::hget(
                CommodityWarehouse::CACHE_STOCK_COUNT_NAME . '-' . $commodity->warehouse_id,
                $commodity->commodity_id
            );
        }

        return response()->json($commodityList);
    }

    public function store(Request $request)
    {
        $res = $request->json();
        $data = [];
        foreach ($res as $key => $val) {
            $row['SKU'] = $val['Number'];
            $row['width'] = $val['Size']['Width'];
            $row['height'] = $val['Size']['Height'];
            $row['length'] = $val['Size']['Length'];
            $row['weight'] = $val['Weight']['Value'];
            $row['declareChineseName'] = $val['CustomsDeclaration']['DeclaredName'];
            $row['declareEnglishName'] = $val['CustomsDeclaration']['DeclaredName'];
            $row['declareValue'] = $val['CustomsDeclaration']['DeclaredValue']['Amount'];
            $row['user_id'] = Auth::user()->id;
            $data[]  = $row;
        }
        try {
            DB::transaction(function () use ($data) {
                Commodity::create($data);
            }, 1);
        } catch (\Exception $exception) {
            throw new LogicException('创建失败:' . $exception->getMessage());
        }

        return response()->json(['message' => '创建成功'], 200);
    }
}
