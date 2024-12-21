<?php

namespace App\Services\InterfaceV3;

use App\BulkOutboundOrder;
use App\Commodity;
use App\CommodityWarehouse;
use App\InboundOrder;
use App\InboundOrderBox;
use App\InboundOrderBoxItem;
use App\InventoryLog;
use App\OutboundOrder;
use App\Warehouse;
use App\WarehouseStorage;
use App\WarehouseStorageBox;
use App\WarehouseStorageBoxCommodity;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class CommoditiesService
{
    /**
     * User: Yan
     * DateTime: 2024/12/7
     * @param string $barCode
     * @param string $SKU
     * @param string $name
     * 获取产品列表
     * @param $isEnabled
     */
    public function index(string $barCode, string $SKU, string $name, $isEnabled)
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
        if ($isEnabled) {
            $commoditiesQuery = $commoditiesQuery->where('state', $isEnabled);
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
     * @param $multiSkuOrBarCode
     * @param $name
     * @param $isEnabled
     * 查询库存产品列表
     * @return \Illuminate\Contracts\Pagination\LengthAwarePaginator
     */
    public function stockInfoList(string $warehouseId, $multiSkuOrBarCode, $name, $isEnabled)
    {
        $user = Auth::user();
        $commodityTable = (new Commodity())->getTable();
        $commodityWarehousesTable = (new CommodityWarehouse())->getTable();
        $commodityQuery = Commodity::query()
            ->leftJoin($commodityWarehousesTable, function ($join) use ($warehouseId, $commodityWarehousesTable, $commodityTable) {
                $join->on($commodityWarehousesTable . '.commodity_id', '=', $commodityTable . '.id')
                    ->where($commodityWarehousesTable . '.warehouse_id', $warehouseId)
                    ->whereNull($commodityTable . '.deleted_at');
            })->select([
                "{$commodityTable}.id",
                "{$commodityTable}.SKU",
                "{$commodityTable}.declareChineseName",
                "{$commodityTable}.declareEnglishName",
                "{$commodityTable}.barCode",
                "{$commodityTable}.user_id",
                "{$commodityTable}.weight",
                "{$commodityWarehousesTable}.sorting_count"
            ]);

        $commodityQuery
            ->when($isEnabled, function ($query, $isEnabled) {
                return $query->where('state', $isEnabled);
            })
            ->when($user->id, function ($query, $userId) use ($commodityTable) {
                return $query->where("{$commodityTable}.user_id", $userId);
            })
            ->when($multiSkuOrBarCode, function ($query, $multiSkuOrBarCode) {
                $queryMultiSkuOrBarCode = explode(',', $multiSkuOrBarCode);
                if (count($queryMultiSkuOrBarCode) > 1) {
                    return $query->bySKU($queryMultiSkuOrBarCode);
                }
                return $query->bySKU(array_pop($queryMultiSkuOrBarCode));
            })
            ->when($name, function ($query, $name) {
                return $query->where(function ($query) use ($name) {
                    $query->where('declareChineseName', $name)
                        ->orWhere('declareEnglishName', $name);
                });
            });

        $resources = $commodityQuery->paginate(request('perPage', 20));

        $commodityIds = $resources->pluck('id')->toArray();
        $countGroupByType = WarehouseStorage::getCountGroupByType($commodityIds, $warehouseId);

        // 计算在途的产品数量
        $entryTable = (new InboundOrder())->getTable();
        $entryBoxesTable = (new InboundOrderBox())->getTable();
        $entryBoxItemsTable = (new InboundOrderBoxItem())->getTable();
        $shippingCounts = DB::table($entryTable)
            ->join($entryBoxesTable, "{$entryTable}.id", '=', "{$entryBoxesTable}.entry_id")
            ->join($entryBoxItemsTable, "{$entryBoxesTable}.id", '=', "{$entryBoxItemsTable}.box_id")
            ->whereNull("{$entryTable}.deleted_at") // 联表查询需要排除已删除的数据
            ->where("{$entryTable}.warehouse_id", $warehouseId)
            ->whereIn("{$entryTable}.state", InboundOrder::userShippingState())
            ->whereIn("{$entryBoxItemsTable}.commodity_id", $commodityIds)
            ->select("{$entryBoxItemsTable}.commodity_id", DB::raw("sum({$entryBoxItemsTable}.count) as shipping_count"))
            ->groupBy("{$entryBoxItemsTable}.commodity_id")
            ->get()->mapWithKeys(function ($item) {
                return [$item->commodity_id => $item->shipping_count];
            })->toArray();

        // 计算 need_count，包括小包出库单和大宗非转运出库单的需求总数
        $needCounts = DB::table('outbound_orders')
            ->leftJoin('order_items', function ($join) {
                $join->on('outbound_orders.id', '=', 'order_items.orderable_id')
                    ->where('order_items.orderable_type', OutboundOrder::class);
            })
            ->leftJoin('outbound_order_deliveries', 'outbound_orders.id', '=', 'outbound_order_deliveries.order_id')
            ->leftJoin('outbound_order_delivery_items', 'outbound_order_deliveries.id', '=', 'outbound_order_delivery_items.delivery_id')
            ->whereNull('outbound_orders.deleted_at')
            ->where('outbound_orders.warehouse_id', $warehouseId)
            ->whereIn('outbound_orders.state', [
                OutboundOrder::STATE_WAITING_FOR_SORT,
                OutboundOrder::STATE_SORTING,
                OutboundOrder::STATE_SORTED,
                OutboundOrder::STATE_UNCHARGED,
                BulkOutboundOrder::STATE_WAITING_FOR_SHIP,
                BulkOutboundOrder::STATE_WAITING_FOR_SUB_BOX,
                BulkOutboundOrder::STATE_WAITING_FOR_CONFIRM_SUB_BOX,
                BulkOutboundOrder::STATE_WAITING_FOR_TRACKING,
                BulkOutboundOrder::STATE_WAITING_FOR_PACKING_SLIP,
                BulkOutboundOrder::STATE_WAITING_FOR_PACKING_SLIP,
            ])
            ->where('is_transport', false)
            ->whereIn(DB::raw('COALESCE(order_items.commodity_id, outbound_order_delivery_items.commodity_id)'), $commodityIds)
            ->select(
                DB::raw('COALESCE(order_items.commodity_id, outbound_order_delivery_items.commodity_id) as commodity_id'),
                DB::raw('SUM(COALESCE(order_items.count, 0) + COALESCE(outbound_order_delivery_items.count, 0)) as need_count')
            )
            ->groupBy(DB::raw('COALESCE(order_items.commodity_id, outbound_order_delivery_items.commodity_id)'))
            ->get()
            ->mapWithKeys(function ($item) {
                return [$item->commodity_id => $item->need_count];
            })
            ->toArray();

        // 获取产品的流通区、密集区储位信息
        $rackContainers = WarehouseStorage::where('warehouse_id', $warehouseId)
            ->where('storage_area', Warehouse::AREA_RACK)
            ->whereIn('commodity_id', $commodityIds)
            ->get()->mapWithKeys(function ($item) {
                return [$item->commodity_id => $item];
            })->toArray();
        $stackContainers = WarehouseStorage::where('warehouse_id', $warehouseId)
            ->where('storage_area', Warehouse::AREA_STACK)
            ->whereIn('commodity_id', $commodityIds)
            ->get()->mapWithKeys(function ($item) {
                return [$item->commodity_id => $item];
            })->toArray();

        /** @var Commodity $info */
        foreach ($resources->items() as $info) {
            /** @psalm-suppress UndefinedMagicPropertyAssignment */
            $info->in_stock_count_detail = $countGroupByType[$info->id];
            /** @psalm-suppress UndefinedMagicPropertyAssignment */
            $info->in_stock_count = $countGroupByType[$info->id]['total'];
            // 储位信息
            /** @psalm-suppress UndefinedMagicPropertyAssignment */
            $info->has_container_rack = key_exists($info->id, $rackContainers);
            /** @psalm-suppress UndefinedMagicPropertyAssignment */
            $info->container_rack = $info->has_container_rack ? $rackContainers[$info->id] : null;
            /** @psalm-suppress UndefinedMagicPropertyAssignment */
            $info->has_container_stack = key_exists($info->id, $stackContainers);

            $info->need_count = key_exists($info->id, $needCounts) ? $needCounts[$info->id] : 0;
            $info->shipping_count = key_exists($info->id, $shippingCounts) ? $shippingCounts[$info->id] : 0;
        }
        return $resources;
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
        if ($commodities->isEmpty()) {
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
