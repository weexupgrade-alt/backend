<?php

namespace App\Http\Controllers\Api\V3\Services;

use App\BulkOutboundOrder;
use App\Commodity;
use App\CommodityWarehouse;
use App\Exceptions\ApiV3Exception;
use App\Helper;
use App\InboundOrder;
use App\InboundOrderBox;
use App\InboundOrderBoxItem;
use App\OutboundOrder;
use App\Warehouse;
use App\WarehouseStorage;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class CommoditiesService
{
    /**
     * User: Yan
     * DateTime: 2024/12/7
     * @param $request
     * @param string|null $barCodeOrSKU
     * @param string|null $name
     * 获取产品列表
     * @param null $isEnabled
     */
    public function index(
        $request,
        string $barCodeOrSKU = null,
        string $name = null,
        $isEnabled = null,
    ) {
        $commoditiesQuery = Commodity::query()->where('user_id', Auth::user()->id)
            ->orderBy('id');
        if (isset($barCodeOrSKU)) {
            $commoditiesQuery = $commoditiesQuery->where(function ($query) use ($barCodeOrSKU) {
                $query->where('barCode', $barCodeOrSKU);
                $query->orWhere('SKU', $barCodeOrSKU);
            });
        }
        if ($name) {
            $commoditiesQuery = $commoditiesQuery->where(function ($query) use ($name) {
                $query->where('declareChineseName', $name)
                    ->orWhere('declareEnglishName', $name);
            });
        }
        if ($isEnabled) {/** @phpstan-ignore-line */
            $commoditiesQuery = $commoditiesQuery->where('state', $isEnabled);
        }
        $pagination = $commoditiesQuery->paginate($request->input('limit', 50));

        return Helper::simplePaginateResponse($pagination);
    }

    /**
     * User: Yan
     * DateTime: 2024/12/7
     * @param $barCodeOrSKU
     * 获取产品列表详情
     */
    public function show($barCodeOrSKU)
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
     * @param $request
     * @return array[]|LengthAwarePaginator
     */
    public function stockInfoList($request)
    {
        $user = Auth::user();
        $warehouseId = $request->input('warehouseId', Commodity::currentWarehouse()) ?? 1;
        $barCodeOrSKU = $request->input('barCodeOrSKU');
        $name = $request->input('name');
        $isEnabled = $request->input('isEnabled');

        $commodityTable = (new Commodity())->getTable();
        $commodityWarehousesTable = (new CommodityWarehouse())->getTable();
        $commodityQuery = Commodity::query()
            ->leftJoin(
                $commodityWarehousesTable,
                function ($join) use ($warehouseId, $commodityWarehousesTable, $commodityTable) {
                    $join->on($commodityWarehousesTable . '.commodity_id', '=', $commodityTable . '.id')
                    ->where($commodityWarehousesTable . '.warehouse_id', $warehouseId)
                    ->whereNull($commodityTable . '.deleted_at');
                }
            )->select([
                "$commodityTable.id",
                "$commodityTable.SKU",
                "$commodityTable.declareChineseName",
                "$commodityTable.declareEnglishName",
                "$commodityTable.barCode",
                "$commodityTable.user_id",
                "$commodityTable.weight",
                "$commodityWarehousesTable.sorting_count"
            ]);

        $commodityQuery
            ->when($isEnabled, function ($query, $isEnabled) {
                return $query->where('state', $isEnabled);
            })
            ->when($user->id, function ($query, $userId) use ($commodityTable) {
                return $query->where("$commodityTable.user_id", $userId);
            })
            ->when($barCodeOrSKU, function ($query, $barCodeOrSKU) {
                $queryMultiSkuOrBarCode = explode(',', $barCodeOrSKU);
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

        $resources = $commodityQuery->paginate($request->input('limit', 50));

        $commodityIds = $resources->pluck('id')->toArray();
        $countGroupByType = WarehouseStorage::getCountGroupByType($commodityIds, $warehouseId);
        // 计算在途的产品数量
        $entryTable = (new InboundOrder())->getTable();
        $entryBoxesTable = (new InboundOrderBox())->getTable();
        $entryBoxItemsTable = (new InboundOrderBoxItem())->getTable();
        $shippingCounts = DB::table($entryTable)
            ->join($entryBoxesTable, "$entryTable.id", '=', "$entryBoxesTable.entry_id")
            ->join($entryBoxItemsTable, "$entryBoxesTable.id", '=', "$entryBoxItemsTable.box_id")
            ->whereNull("$entryTable.deleted_at") // 联表查询需要排除已删除的数据
            ->where("$entryTable.warehouse_id", $warehouseId)
            ->whereIn("$entryTable.state", InboundOrder::userShippingState())
            ->whereIn("$entryBoxItemsTable.commodity_id", $commodityIds)
            ->select(
                "$entryBoxItemsTable.commodity_id",
                DB::raw("sum($entryBoxItemsTable.count) as shipping_count")
            )
            ->groupBy("$entryBoxItemsTable.commodity_id")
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
            ->leftJoin(
                'outbound_order_delivery_items',
                'outbound_order_deliveries.id',
                '=',
                'outbound_order_delivery_items.delivery_id'
            )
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
            ->whereIn(DB::raw(
                'COALESCE(order_items.commodity_id, outbound_order_delivery_items.commodity_id)'
            ), $commodityIds)
            ->select(
                DB::raw(
                    'COALESCE(order_items.commodity_id, outbound_order_delivery_items.commodity_id) as commodity_id'
                ),
                DB::raw(
                    'SUM(COALESCE(order_items.count, 0) + COALESCE(outbound_order_delivery_items.count, 0)) as need_count'
                )
            )
            ->groupBy(DB::raw('COALESCE(order_items.commodity_id, outbound_order_delivery_items.commodity_id)'))
            ->get()
            ->mapWithKeys(function ($item) {
                return [$item->commodity_id => $item->need_count];
            })
            ->toArray();

        // 获取产品的流通区、密集区储位信息
        $rackContainers = WarehouseStorage::query()->where('warehouse_id', $warehouseId)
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
//            $info->in_stock_count_detail = $countGroupByType[$info->id];
            /** @psalm-suppress UndefinedMagicPropertyAssignment */
            $info->in_stock_count_detail = (object)[];
            $info->in_stock_count_detail->in_stock_count = $countGroupByType[$info->id]['total']; // 剩余库存
            /** @psalm-suppress UndefinedMagicPropertyAssignment */
            $info->in_stock_count_detail->available_stock_count = $countGroupByType[$info->id]['total'] - $countGroupByType[$info->id]['lock_total_count']; // 可用库存
            /** @psalm-suppress UndefinedMagicPropertyAssignment */
            $info->in_stock_count_detail->sorting_count = $countGroupByType[$info->id]['lock_total_count']; // 被锁定的库存
            // 储位信息
            /** @psalm-suppress UndefinedMagicPropertyAssignment */
            $info->has_container_rack = key_exists($info->id, $rackContainers);
            /** @psalm-suppress UndefinedMagicPropertyAssignment */
            $info->container_rack = $info->has_container_rack ? $rackContainers[$info->id] : null;
            /** @psalm-suppress UndefinedMagicPropertyAssignment */
            $info->has_container_stack = key_exists($info->id, $stackContainers);
//
//            $info->need_count = key_exists($info->id, $needCounts) ? $needCounts[$info->id] : 0;
//            $info->shipping_count = key_exists($info->id, $shippingCounts) ? $shippingCounts[$info->id] : 0;
        }
        return Helper::simplePaginateResponse($resources);
    }

    /**
     * User: Yan
     * DateTime: 2024/12/7
     * @param string $barCodeOrSKU
     * 查询库存产品详情
     * @throws ApiV3Exception
     */
    public function stockInfo(string $barCodeOrSKU, int $warehouseId)
    {
        $user = Auth::user();
        $commodityTable = (new Commodity())->getTable();
        $commodityWarehousesTable = (new CommodityWarehouse())->getTable();
        $commodityQuery = Commodity::query()
            ->leftJoin(
                $commodityWarehousesTable,
                function ($join) use ($commodityWarehousesTable, $commodityTable) {
                    $join->on($commodityWarehousesTable . '.commodity_id', '=', $commodityTable . '.id')
                        ->whereNull($commodityTable . '.deleted_at');
                }
            )->select([
                "$commodityTable.id",
                "$commodityTable.SKU",
                "$commodityTable.declareChineseName",
                "$commodityTable.declareEnglishName",
                "$commodityTable.barCode",
                "$commodityTable.user_id",
                "$commodityTable.weight",
                "$commodityWarehousesTable.sorting_count"
            ]);

        $commodityQuery
            ->when($user->id, function ($query, $userId) use ($commodityTable) {
                return $query->where("$commodityTable.user_id", $userId);
            })
            ->where(function ($query) use ($barCodeOrSKU) {
                $query->where('barCode', $barCodeOrSKU)
                    ->orWhere('SKU', $barCodeOrSKU);
            });
        $resources = $commodityQuery->first();
        if (!$resources) {
            throw new ApiV3Exception('未找到产品');
        }
        $commodityIds = [$resources->id];
        $countGroupByType = WarehouseStorage::getCountGroupByType($commodityIds, $warehouseId);

        // 计算在途的产品数量
        $entryTable = (new InboundOrder())->getTable();
        $entryBoxesTable = (new InboundOrderBox())->getTable();
        $entryBoxItemsTable = (new InboundOrderBoxItem())->getTable();
        $shippingCounts = DB::table($entryTable)
            ->join($entryBoxesTable, "$entryTable.id", '=', "$entryBoxesTable.entry_id")
            ->join($entryBoxItemsTable, "$entryBoxesTable.id", '=', "$entryBoxItemsTable.box_id")
            ->whereNull("$entryTable.deleted_at") // 联表查询需要排除已删除的数据
            ->where("$entryTable.warehouse_id", $warehouseId)
            ->whereIn("$entryTable.state", InboundOrder::userShippingState())
            ->whereIn("$entryBoxItemsTable.commodity_id", $commodityIds)
            ->select(
                "$entryBoxItemsTable.commodity_id",
                DB::raw("sum($entryBoxItemsTable.count) as shipping_count")
            )
            ->groupBy("$entryBoxItemsTable.commodity_id")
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
            ->leftJoin(
                'outbound_order_delivery_items',
                'outbound_order_deliveries.id',
                '=',
                'outbound_order_delivery_items.delivery_id'
            )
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
            ->whereIn(DB::raw(
                'COALESCE(order_items.commodity_id, outbound_order_delivery_items.commodity_id)'
            ), $commodityIds)
            ->select(
                DB::raw(
                    'COALESCE(order_items.commodity_id, outbound_order_delivery_items.commodity_id) as commodity_id'
                ),
                DB::raw(
                    'SUM(COALESCE(order_items.count, 0) + COALESCE(outbound_order_delivery_items.count, 0)) as need_count'
                )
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

        /** @psalm-suppress UndefinedMagicPropertyAssignment */
//        $resources->in_stock_count_detail = $countGroupByType[$resources->id];
        $resources->in_stock_count_detail = (object)[];
        /** @psalm-suppress UndefinedMagicPropertyAssignment */
        $resources->in_stock_count_detail->in_stock_count = $countGroupByType[$resources->id]['total']; // 剩余库存
        /** @psalm-suppress UndefinedMagicPropertyAssignment */
        $resources->in_stock_count_detail->available_stock_count = $countGroupByType[$resources->id]['total'] - $countGroupByType[$resources->id]['lock_total_count']; // 可用库存
        /** @psalm-suppress UndefinedMagicPropertyAssignment */
        $resources->in_stock_count_detail->sorting_count = $countGroupByType[$resources->id]['lock_total_count']; // 被锁定的库存
        // 储位信息
        /** @psalm-suppress UndefinedMagicPropertyAssignment */
        $resources->has_container_rack = key_exists($resources->id, $rackContainers);
        /** @psalm-suppress UndefinedMagicPropertyAssignment */
        $resources->container_rack = $resources->has_container_rack ? $rackContainers[$resources->id] : null;
        /** @psalm-suppress UndefinedMagicPropertyAssignment */
        $resources->has_container_stack = key_exists($resources->id, $stackContainers);
//        $resources->need_count = key_exists($resources->id, $needCounts) ? $needCounts[$resources->id] : 0;
//        $resources->shipping_count = key_exists($resources->id, $shippingCounts) ? $shippingCounts[$resources->id] : 0;
        return $resources;
    }
}
