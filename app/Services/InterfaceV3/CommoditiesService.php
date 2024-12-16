<?php

namespace App\Services\InterfaceV3;

use App\Commodity;
use App\CommodityWarehouse;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;

class CommoditiesService
{
    /**
     * User: Yan
     * DateTime: 2024/12/7
     * @param string $barCode
     * @param string $SKU
     * @param string $name
     * @return LengthAwarePaginator 获取产品列表
     * 获取产品列表
     */
    public function index(string $barCode, string $SKU, string $name): LengthAwarePaginator
    {
        $commoditiesQuery = Commodity::query()->where('user_id', Auth::user()->id)
            ->orderBy('id');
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
        return $commoditiesQuery->paginate(request('limit', 50));
    }

    /**
     * User: Yan
     * DateTime: 2024/12/7
     * @param $barCodeOrSKU
     * @return object 获取产品列表详情
     * 获取产品列表详情
     */
    public function show($barCodeOrSKU): object
    {
        return Commodity::query()->where('user_id', Auth::user()->id)
            ->where(function ($query) use ($barCodeOrSKU) {
                $query->where('barCode', $barCodeOrSKU)
                    ->orWhere('SKU', $barCodeOrSKU);
            })->first();
    }

    /**
     * User: Yan
     * DateTime: 2024/12/7
     * @param string $warehouseId
     * @return array
     * 查询库存产品列表
     */
    public function stockInfoList(string $warehouseId): array
    {
        $query = CommodityWarehouse::query()->select(
            [
                'id', 'commodity_id', 'total_mounted_count', 'warehouse_id', 'sorting_count'
            ]
        )
            ->with('commodity')
            ->whereHas('commodity', function ($q) {
                $q->where('user_id', Auth::user()->id);
            })
            ->orderBy('commodity_id');
        if ($warehouseId) {
            $query = $query->where('warehouse_id', $warehouseId);
        }
        $commodities = $query->paginate(50);
        if (!$commodities) {
            return [];
        }
        $commodityList = [];
        foreach ($commodities->items() as $key => $commodity) {
            $commodityList[$key]['id'] = $commodity->commodity_id;
            $commodityList[$key]['warehouse_id'] = $commodity->warehouse_id;
            $commodityList[$key]['SKU'] = $commodity->commodity->SKU;
            list($availableCount, $totalCount,) = $commodity->commodity->getAvailableCount($commodity->warehouse_id);
            $commodityList[$key]['totalCount'] = $totalCount;
        }
        $commodities = $commodities->toArray();
        $commodities['data'] = $commodityList;
        return $commodities;
    }

    /**
     * User: Yan
     * DateTime: 2024/12/7
     * @param string $barCodeOrSKU
     * @param string $warehouseId
     * @return array
     * 查询库存产品详情
     */
    public function stockInfo(string $barCodeOrSKU, string $warehouseId): array
    {
        $query = CommodityWarehouse::query()->select(
            [
                'id', 'commodity_id', 'total_mounted_count', 'warehouse_id', 'sorting_count'
            ]
        )
            ->with('commodity')
            ->whereHas('commodity', function ($q) use ($barCodeOrSKU) {
                $q->where('user_id', Auth::user()->id)
                    ->where(function ($query) use ($barCodeOrSKU) {
                        $query->where('barCode', 'like', "%$barCodeOrSKU%")
                            ->orWhere('SKU', 'like', "%$barCodeOrSKU%");
                    });
            });
        if ($warehouseId) {
            $query = $query->where('warehouse_id', $warehouseId);
        }
        $commodities = $query->get();
        if (!$commodities) {
            return [];
        }
        $commodityList = [];
        foreach ($commodities as $key => $commodity) {
            $commodityList[$key]['id'] = $commodity->commodity_id;
            $commodityList[$key]['warehouse_id'] = $commodity->warehouse_id;
            $commodityList[$key]['SKU'] = $commodity->commodity->SKU;
            list($availableCount, $totalCount,) = $commodity->commodity->getAvailableCount($commodity->warehouse_id);
            $commodityList[$key]['totalCount'] = $totalCount;
        }
        return $commodityList;
    }
}
