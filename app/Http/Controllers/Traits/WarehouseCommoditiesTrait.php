<?php

namespace App\Http\Controllers\Traits;

use App\BulkOutboundOrder;
use App\Commodity;
use App\CommodityWarehouse;
use App\Helper;
use App\InboundOrder;
use App\InboundOrderBox;
use App\InboundOrderBoxItem;
use App\InventoryLog;
use App\OutboundOrder;
use App\Services\AsyncTask\AsyncTaskService;
use App\Services\AsyncTask\ExcelWriter\Manager\Client\Warehouse\WarehouseCommoditiesClientExcelWriter;
use App\Services\AsyncTask\ExcelWriter\Manager\Host\Warehouse\WarehouseCommoditiesExcelWriter;
use App\Services\AsyncTask\ExcelWriter\Service\Warehouse\WarehouseCommodityHostWriter;
use App\Services\AsyncTask\ExcelWriter\Service\Warehouse\WarehouseCommodityWriter;
use App\Services\Notify\Feishu;
use App\Services\SnowflakeService;
use App\Warehouse;
use App\WarehouseStorage;
use App\WarehouseStorageBox;
use App\WarehouseStorageBoxCommodity;
use Exception;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use LogicException;

trait WarehouseCommoditiesTrait
{
    use ResponseJSON;

    /**
     * @param $request
     * @param $params
     * @return \Illuminate\Http\JsonResponse
     * @throws \App\Exceptions\LogicException
     * @deprecated  大宗小包合并此方法废弃，重新实现
     */
    public function getIndexList($request, $params = [])
    {
        Helper::deprecatedLog('WarehouseCommoditiesTrait.getIndexList');
        $startTime = date('Y-m-d H:i:s', time());
        $barCode = $request->input('barCode');
        $isEnabled = $request->input('enabled');
        $exportExcel = $request->input('exportExcel', false);
        $chineseName = $request->input('chineseName');
        $englishName = $request->input('englishName');
        $warehouseId = $request->inputValueEmptyDefault('warehouseId', Commodity::currentWarehouse());
        $perPage = $request->input('perPage', 20);
        $orderBy = $request->input('orderBy');
        $orderDir = $request->input('orderDir');

        // CLIENT 端指定
        $userId = isset($params['userId']) ? $params['userId'] : null;
        $isUser = isset($params['isUser']) ? $params['isUser'] : false;
        // HOST 端请求参数
        $containerId = isset($params['containerId']) ? $params['containerId'] : null;
        $storageArea = isset($params['storageArea']) ? $params['storageArea'] : null;

        $query = Commodity::query();

        // 查询储位时，因为需要返回库存总数，不能直接JOIN查询，所以需要先查询出commodity_id，再做库存总数查询
        $queryCommodityIds = [];
        if ($containerId && $storageArea) {
            $tmpIds = WarehouseStorageBoxCommodity::where('warehouse_id', $warehouseId)
                ->where('storage_area', $storageArea)
                ->where('container_id', $containerId)
                ->whereNull('released_at')
                ->pluck('commodity_id')
                ->unique()
                ->toArray();
            $queryCommodityIds = $tmpIds;
        } elseif ($containerId) {
            $tmpIds = WarehouseStorageBoxCommodity::where('warehouse_id', $warehouseId)
                ->where('container_id', $containerId)
                ->whereNull('released_at')
                ->pluck('commodity_id')
                ->toArray();
            $queryCommodityIds = array_unique(array_merge($queryCommodityIds, $tmpIds));
        } elseif ($storageArea) {
            $tmpIds = WarehouseStorageBoxCommodity::where('warehouse_id', $warehouseId)
                ->where('storage_area', $storageArea)
                ->whereNull('released_at')
                ->pluck('commodity_id')
                ->toArray();
            $queryCommodityIds = array_unique(array_merge($queryCommodityIds, $tmpIds));
        }
        if (!empty($queryCommodityIds)) {
            $query->whereIn('id', $queryCommodityIds);
        } elseif ($containerId || $storageArea) {
            // 指定储位信息，没有查到储位，也就没有产品数据，返回空
            return $this->response(['data' => ['data' => [], 'total' => 0]]);
        }

        if ($userId) {
            $query->where('user_id', $userId);
        }

        if ($barCode) {
            $queryBarCodes = explode(',', $barCode);
            // 查询时注意用户隔离，ORWHERE 不能放在外层，会使其他条件失效
            if (count($queryBarCodes) > 1) {
                $query->where(function ($query) use ($queryBarCodes) {
                    $query->whereIn('barCode', $queryBarCodes)->orWhereIn('SKU', $queryBarCodes);
                });
            } else {
                // 单个产品 SKU 或条码 使用模糊查询
                $query->where(function ($query) use ($barCode) {
                    $query->where('barCode', 'like', '%' . $barCode . '%')
                        ->orWhere('SKU', 'like', '%' . $barCode . '%');
                });
            }
        }

        if ($chineseName) {
            $query->where('declareChineseName', $chineseName);
        }

        if ($englishName) {
            $query->where('declareEnglishName', $englishName);
        }

        if ($isEnabled !== null) {
            $queryState = $isEnabled == 'true' ? 'enabled' : 'disabled';
            $query->where('state', $queryState);
        }

        // 在库查询
        $storageQuery = WarehouseStorageBoxCommodity::query()
            ->where('warehouse_id', $warehouseId)
            ->select('warehouse_id', 'commodity_id', DB::raw('sum(mounted_count) as count'))
            ->groupBy('warehouse_id', 'commodity_id');
        $query->leftJoinSub($storageQuery, 'in_stock', function ($join) {
            // 若commodity表(commodities)改名，此处也要改
            $join->on('in_stock.commodity_id', '=', 'v2_commodities.id');
        }) //left join 会有null值的情况，所以用coalesce判断为null返回0，不影响排序判断
        ->select('v2_commodities.*', DB::raw('coalesce(in_stock.count,0) as in_stock_count'));

        // 库存排序
        if ($orderBy == 'in_stock_count') {
            $query->orderBy('in_stock_count', $orderDir);
            $query->orderByDesc('v2_commodities.id');
        } else {
            $query->orderByDesc('v2_commodities.id');
        }
        $result = [];
        if ($exportExcel) {
            $result = $query->get();
        } else {
            $result = $query->paginate($perPage);
        }

        // 取出产品ID，后续批量查询用
        $commodityIds = $result->pluck('id')->toArray();
        // 计算「运输中(userShippingState)」的产品数量
        $shippingCounts = DB::table('v2_warehouse_entries')
            ->join('v2_warehouse_entry_boxes', 'v2_warehouse_entries.id', '=', 'v2_warehouse_entry_boxes.entry_id')
            ->join('v2_warehouse_entry_box_items', 'v2_warehouse_entry_boxes.id', '=', 'v2_warehouse_entry_box_items.box_id')
            ->whereNull('v2_warehouse_entries.deleted_at') // 联表查询需要排除已删除的数据
            ->where('v2_warehouse_entries.warehouse_id', $warehouseId)
            ->whereIn('v2_warehouse_entries.state', InboundOrder::userShippingState())
            ->where("v2_warehouse_entries.data_type", 'commodity')
            ->whereIn('v2_warehouse_entry_box_items.commodity_id', $commodityIds)
            ->select('v2_warehouse_entry_box_items.commodity_id', DB::raw('sum(v2_warehouse_entry_box_items.count) as shipping_count'))
            ->groupBy('v2_warehouse_entry_box_items.commodity_id')
            ->get()->mapWithKeys(function ($item) {
                return [$item->commodity_id => $item->shipping_count];
            })->toArray();
        // 计算 need_count 取所有当前未完成订单里 对该货物的需求总数
        $needCounts = DB::table('outbound_orders')
            ->join('order_items', 'outbound_orders.id', '=', 'order_items.orderable_id')
            ->whereNull('outbound_orders.deleted_at') // 联表查询需要排除已删除的数据
            ->where('order_items.orderable_type', OutboundOrder::class)
            ->where('outbound_orders.warehouse_id', $warehouseId)
            ->whereIn('outbound_orders.state', [OutboundOrder::STATE_WAITING_FOR_SORT, OutboundOrder::STATE_SORTING, OutboundOrder::STATE_SORTED, OutboundOrder::STATE_UNCHARGED])
            ->whereIn('order_items.commodity_id', $commodityIds)
            ->select('order_items.commodity_id', DB::raw('sum(order_items.count) as need_count'))
            ->groupBy('order_items.commodity_id')
            ->get()->mapWithKeys(function ($item) {
                return [$item->commodity_id => $item->need_count];
            })->toArray();
        // 计算 sorting_count 为当前占用数量
        $sortingCounts = CommodityWarehouse::where('warehouse_id', $warehouseId)
            ->whereIn('commodity_id', $commodityIds)
            ->get()->mapWithKeys(function ($item) {
                return [$item->commodity_id => $item->sorting_count];
            })->toArray();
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

        foreach ($result as $item) {
            // 冗余字段赋值
            $item->commodity_id = $item->id;
            $item->warehouse_id = $warehouseId;
            // 计算 need_count, sorting_cout, shipping_count
            $item->need_count = key_exists($item->id, $needCounts) ? $needCounts[$item->id] : 0;
            $item->sorting_count = key_exists($item->id, $sortingCounts) ? $sortingCounts[$item->id] : 0;
            $item->shipping_count = key_exists($item->id, $shippingCounts) ? $shippingCounts[$item->id] : 0;
            // 储位信息
            $item->has_container_rack = key_exists($item->id, $rackContainers);
            $item->container_rack = $item->has_container_rack ? $rackContainers[$item->id] : null;
            $item->has_container_stack = key_exists($item->id, $stackContainers);
        }

        if ($exportExcel) {
            /** @var Warehouse $warehouse */
            $warehouse = Warehouse::query()->find($warehouseId);
            $data = ['resources' => $result, 'warehouseId' => $warehouseId, 'warehouseCode' => $warehouse->code];
            if ($isUser) {
                try {
                    $filename = WarehouseCommoditiesClientExcelWriter::getExcelName($userId ?: Auth::user()->id, $warehouse->code);
                    $dataRedis['list'] = (new WarehouseCommodityHostWriter($data, $filename))->toDataArray();
                    $makeData = WarehouseCommoditiesClientExcelWriter::makeNew(
                        [SnowflakeService::getInstance()->snowflake->id()],
                        Auth::user(),
                        [
                            'taskHash' => [
                                'barCode' => $barCode,
                                'enabled' => $isEnabled,
                                'exportExcel' => $exportExcel,
                                'chineseName' => $chineseName,
                                'englishName' => $englishName,
                                'warehouseId' => $warehouseId,
                                'perPage' => $perPage,
                                'orderBy' => $orderBy,
                                'orderDir' => $orderDir,
                            ],
                            'concurrency' => WarehouseCommoditiesClientExcelWriter::$concurrency
                        ],
                        $startTime
                    );
                    $dataRedis['id'] = $makeData->getModelId();
                    $dataRedis['exportName'] = $filename;
                    // 抛入异步服务处理excel导出
                    $res = (new AsyncTaskService())->redisLPush(WarehouseCommoditiesClientExcelWriter::TYPE, $dataRedis);
                    return $this->response([
                        'res' => $res,
                        'taskName' => $dataRedis['exportName'],
                        'id' => $makeData->getModelId()]);
                } catch (LogicException | Exception $e) {
                    $message = $e->getMessage();
                    $traceText = $e->getTraceAsString();
                    Feishu::sendNotifyText(
                        WarehouseCommoditiesClientExcelWriter::$name .
                        "异常信息 {$message}，trace：" . str_limit($traceText, 1000),
                        Feishu::LEVEL_WARN
                    );
                    Helper::writeLog('async_excel_writer_log', $message);
                    throw new \App\Exceptions\LogicException($e->getMessage());
                }
            }
            $user = Auth::guard('admin')->user();
            try {
                $filename = WarehouseCommoditiesExcelWriter::getExcelName($user->id, $warehouse->code);
                $dataRedis['list'] = (new WarehouseCommodityWriter($data, $filename))->toDataArray();
                $makeData = WarehouseCommoditiesExcelWriter::makeNew(
                    [SnowflakeService::getInstance()->snowflake->id()],
                    $user,
                    [
                        'taskHash' => [
                            'barCode' => $barCode,
                            'enabled' => $isEnabled,
                            'exportExcel' => $exportExcel,
                            'chineseName' => $chineseName,
                            'englishName' => $englishName,
                            'warehouseId' => $warehouseId,
                            'perPage' => $perPage,
                            'orderBy' => $orderBy,
                            'orderDir' => $orderDir,
                        ],
                        'concurrency' => WarehouseCommoditiesExcelWriter::$concurrency
                    ],
                    $startTime
                );
                $dataRedis['id'] = $makeData->getModelId();
                $dataRedis['exportName'] = $filename;
                // 抛入异步服务处理excel导出
                $res = (new AsyncTaskService())
                    ->redisLPush(WarehouseCommoditiesExcelWriter::TYPE, $dataRedis);
                return $this->response([
                    'res' => $res,
                    'taskName' => $dataRedis['exportName'],
                    'id' => $makeData->getModelId()]);
            } catch (LogicException | Exception $e) {
                $message = $e->getMessage();
                $traceText = $e->getTraceAsString();
                Feishu::sendNotifyText(
                    WarehouseCommoditiesExcelWriter::$name . "异常信息 {$message}，trace：" . str_limit($traceText, 1000),
                    Feishu::LEVEL_WARN
                );
                Helper::writeLog('async_excel_writer_log', $message);
                throw new \App\Exceptions\LogicException($e->getMessage());
            }
        }

        return $this->response($result);
    }

    /**
     * 大宗小包合并，新库存列表接口
     * @param $request
     * @param $params
     * @return \Illuminate\Http\JsonResponse
     * @throws \App\Exceptions\LogicException
     */
    public function getNewIndexList($request, $params = [])
    {
        $startTime = date('Y-m-d H:i:s', time());
        $multiSkuOrBarCode = $request->input('multiSkuOrBarCode');
        $categoryId = $request->input('categoryId');
        $name = $request->input('name');
        $isEnabled = $request->input('isEnabled');
        $warehouseId = $request->inputValueEmptyDefault('warehouseId', Commodity::currentWarehouse());
        $exportExcel = $request->input('exportExcel', false);

        $orderBy = $request->input('orderBy', 'id');
        $orderDir = $request->input('orderDir', 'asc');

        // CLIENT 端指定
        $userId = isset($params['userId']) ? $params['userId'] : null;
        $isUser = isset($params['isUser']) ? $params['isUser'] : false;
        // HOST 端请求参数
        $containerId = isset($params['containerId']) ? $params['containerId'] : null;
        $storageArea = isset($params['storageArea']) ? $params['storageArea'] : null;

        $commodityTable = (new Commodity())->getTable();
        $commodityWarehousesTable = (new CommodityWarehouse())->getTable();
        $storageTable = (new WarehouseStorage())->getTable();
        $storageBoxesTable = (new WarehouseStorageBox())->getTable();
        $storageBoxCommodityTable = (new WarehouseStorageBoxCommodity())->getTable();
        $commodityQuery = Commodity::query()
            ->leftJoin($commodityWarehousesTable, function ($join) use ($warehouseId, $commodityWarehousesTable, $commodityTable) {
                $join->on($commodityWarehousesTable . '.commodity_id', '=', $commodityTable . '.id')
                    ->where($commodityWarehousesTable . '.warehouse_id', $warehouseId)
                    ->whereNull($commodityTable . '.deleted_at')
                    ->whereNull($commodityWarehousesTable . '.deleted_at');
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

        // 查询储位时，因为需要返回库存总数，不能直接JOIN查询，所以需要先查询出commodity_id，再做库存总数查询
        $queryCommodityIds = [];
        if ($containerId && $storageArea) {
            $tmpIds = WarehouseStorageBoxCommodity::query()/** @phpstan-ignore-line */
            ->whereHas('box.container', function (Builder $query) use ($containerId, $warehouseId) {
                $query->where('warehouse_id', $warehouseId)
                    ->where(function (Builder $query) use ($containerId) {
                        $query->where('container_id', $containerId)
                            ->orWhere('letter_container_id', $containerId);
                    });
            })
                ->where('storage_area', $storageArea) // 目前大宗的数据该字段为 null 字段同步以后可用
                ->whereNull('released_at')
                ->pluck('commodity_id')
                ->unique()
                ->toArray();
            $queryCommodityIds = $tmpIds;
        } elseif ($containerId) {
            $tmpIds = WarehouseStorageBoxCommodity::query()/** @phpstan-ignore-line */
            ->whereHas('box.container', function (Builder $query) use ($containerId, $warehouseId) {
                $query->where('warehouse_id', $warehouseId)
                    ->where(function (Builder $query) use ($containerId) {
                        $query->where('container_id', $containerId)
                            ->orWhere('letter_container_id', $containerId);
                    });
            })
                ->whereNull('released_at')
                ->pluck('commodity_id')
                ->toArray();
            $queryCommodityIds = array_unique(array_merge($queryCommodityIds, $tmpIds));
        } elseif ($storageArea) {
            $tmpIds = WarehouseStorageBoxCommodity::query()/** @phpstan-ignore-line */
            ->whereHas('box.container', function (Builder $query) use ($warehouseId) {
                $query->where('warehouse_id', $warehouseId);
            })
                ->where('storage_area', $storageArea) // 目前大宗的数据该字段为 null 字段同步以后可用
                ->whereNull('released_at')
                ->pluck('commodity_id')
                ->toArray();
            $queryCommodityIds = array_unique(array_merge($queryCommodityIds, $tmpIds));
        }

        if (!empty($queryCommodityIds)) {
            $commodityQuery->whereIn("{$commodityTable}.id", $queryCommodityIds);
        } elseif ($containerId || $storageArea) {
            // 指定储位信息，没有查到储位，也就没有产品数据，返回空
            return $this->response(['data' => ['data' => [], 'total' => 0]]);
        }


        // 如果 order_by 在 ['in_stock_count', 'bulk_warehouse_entry','warehouse_entry_total', 'from_commodity', 'return_plan_entry'] 中，则按照对应库存数量排序
        if (in_array($orderBy, ['in_stock_count', 'bulk_warehouse_entry', 'warehouse_entry_total', 'from_commodity', 'return_plan_entry'])) {
            $commodityQuery = $commodityQuery
                ->leftJoin($storageBoxCommodityTable, function ($join) use (
                    $orderBy,
                    $warehouseId,
                    $storageBoxCommodityTable,
                    $commodityTable,
                    $storageBoxesTable,
                    $storageTable
                ) {
                    $whereSource = "";
                    if ($orderBy != 'in_stock_count') {
                        if ($orderBy == 'bulk_warehouse_entry' || $orderBy == 'warehouse_entry_total') {
                            //需要兼容原有小包的warehouse_entry
                            $warehouseEntry = InventoryLog::CHANGE_METHOD_WARE_HOUSE_ENTRY;
                            $whereSource = "and {$storageBoxCommodityTable}.source in ('bulk_warehouse_entry','{$warehouseEntry}')";
                        } else {
                            $whereSource = "and {$storageBoxCommodityTable}.source = '$orderBy'";
                        }
                    }
                    $whereRaw = "{$storageBoxCommodityTable}.box_id in (
                    select id from {$storageBoxesTable} where container_id in (
                        select id from {$storageTable} where warehouse_id = $warehouseId
                    )
                )
                $whereSource";

                    $join->on("{$storageBoxCommodityTable}.commodity_id", '=', "{$commodityTable}.id")
                        ->where("{$storageBoxCommodityTable}.deleted_at", null)
                        ->where("{$storageBoxCommodityTable}.mounted_count", ">", 0)
                        ->whereRaw($whereRaw);
                });
            $orderRaw = "sum({$storageBoxCommodityTable}.mounted_count) $orderDir";
            $orderRaw .= $orderDir == "desc" ? " nulls last" : " nulls first"; # 正确处理 null 值的顺序
            $commodityQuery = $commodityQuery->groupBy(["{$commodityTable}.id", "{$commodityWarehousesTable}.sorting_count"])
                ->orderByRaw($orderRaw)->orderBy('id');
        }


        $commodityQuery
            ->when($isEnabled, function ($query, $isEnabled) {
                return $query->where('state', $isEnabled === 'true' ? 'enabled' : 'disabled');
            })
            ->when($userId, function ($query, $userId) use ($commodityTable) {
                return $query->where("{$commodityTable}.user_id", $userId);
            })
            ->when($multiSkuOrBarCode, function ($query, $multiSkuOrBarCode) {
                $queryMultiSkuOrBarCode = explode(',', $multiSkuOrBarCode);
                if (count($queryMultiSkuOrBarCode) > 1) {
                    return $query->bySKU($queryMultiSkuOrBarCode);
                }
                return $query->bySKU(array_pop($queryMultiSkuOrBarCode));
            })
            ->when($categoryId, function ($query, $categoryId) {
                return $query->where('category_id', $categoryId);
            })
            ->when($name, function ($query, $name) {
                return $query->where(function ($query) use ($name) {
                    $query->where('declareChineseName', $name)
                        ->orWhere('declareEnglishName', $name);
                });
            });

        if ($exportExcel) {
            $resources = $commodityQuery->get();
        } else {
            $resources = $commodityQuery->paginate(request('perPage', 20));
        }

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
            ->whereNull("{$entryBoxesTable}.deleted_at")
            ->whereNull("{$entryBoxItemsTable}.deleted_at")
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
            ->whereNull('order_items.deleted_at')
            ->whereNull('outbound_order_deliveries.deleted_at')
            ->whereNull('outbound_order_delivery_items.deleted_at')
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
        foreach ($resources as $info) {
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

        if ($exportExcel) {
            /** @var Warehouse $warehouse */
            $warehouse = Warehouse::query()->find($warehouseId);
            $data = ['resources' => $resources, 'warehouseId' => $warehouseId, 'warehouseCode' => $warehouse->code];
            if ($isUser) {
                try {
                    $filename = WarehouseCommoditiesClientExcelWriter::getExcelName($userId, $warehouse->code);
                    $dataRedis['list'] = (new WarehouseCommodityHostWriter($data, $filename))->toDataArray();
                    $makeData = WarehouseCommoditiesClientExcelWriter::makeNew(
                        [SnowflakeService::getInstance()->snowflake->id()],
                        Auth::user(),
                        [
                            'taskHash' => [
                                'multiSkuOrBarCode' => $multiSkuOrBarCode,
                                'categoryId' => $categoryId,
                                'name' => $name,
                                'isEnabled' => $isEnabled,
                                'warehouseId' => $warehouseId,
                                'userId' => $userId,
                                'storageArea' => $storageArea,
                                'containerId' => $containerId,
                                'perPage' => $containerId,
                                'orderBy' => $orderBy,
                                'orderDir' => $orderDir,
                            ],
                            'concurrency' => WarehouseCommoditiesClientExcelWriter::$concurrency
                        ],
                        $startTime
                    );
                    $dataRedis['id'] = $makeData->getModelId();
                    $dataRedis['exportName'] = $filename;
                    // 抛入异步服务处理excel导出
                    $res = (new AsyncTaskService())->redisLPush(WarehouseCommoditiesClientExcelWriter::TYPE, $dataRedis);
                    return $this->response([
                        'res' => $res,
                        'taskName' => $dataRedis['exportName'],
                        'id' => $makeData->getModelId()]);
                } catch (LogicException | Exception $e) {
                    $message = $e->getMessage();
                    $traceText = $e->getTraceAsString();
                    Feishu::sendNotifyText(
                        WarehouseCommoditiesClientExcelWriter::$name .
                        "异常信息 {$message}，trace：" . str_limit($traceText, 1000),
                        Feishu::LEVEL_WARN
                    );
                    Helper::writeLog('async_excel_writer_log', $message);
                    throw new \App\Exceptions\LogicException($e->getMessage());
                }
            }
            $user = Auth::guard('admin')->user();
            try {
                $filename = WarehouseCommoditiesExcelWriter::getExcelName($user->id, $warehouse->code);
                $dataRedis['list'] = (new WarehouseCommodityWriter($data, $filename))->toDataArray();
                $makeData = WarehouseCommoditiesExcelWriter::makeNew(
                    [SnowflakeService::getInstance()->snowflake->id()],
                    $user,
                    [
                        'taskHash' => [
                            'multiSkuOrBarCode' => $multiSkuOrBarCode,
                            'categoryId' => $categoryId,
                            'name' => $name,
                            'isEnabled' => $isEnabled,
                            'warehouseId' => $warehouseId,
                            'userId' => $userId,
                            'storageArea' => $storageArea,
                            'containerId' => $containerId,
                            'perPage' => $containerId,
                            'orderBy' => $orderBy,
                            'orderDir' => $orderDir,
                        ],
                        'concurrency' => WarehouseCommoditiesExcelWriter::$concurrency
                    ],
                    $startTime
                );
                $dataRedis['id'] = $makeData->getModelId();
                $dataRedis['exportName'] = $filename;
                // 抛入异步服务处理excel导出
                $res = (new AsyncTaskService())
                    ->redisLPush(WarehouseCommoditiesExcelWriter::TYPE, $dataRedis);
                return $this->response([
                    'res' => $res,
                    'taskName' => $dataRedis['exportName'],
                    'id' => $makeData->getModelId()]);
            } catch (LogicException | Exception $e) {
                $message = $e->getMessage();
                $traceText = $e->getTraceAsString();
                Feishu::sendNotifyText(
                    WarehouseCommoditiesExcelWriter::$name . "异常信息 {$message}，trace：" . str_limit($traceText, 1000),
                    Feishu::LEVEL_WARN
                );
                Helper::writeLog('async_excel_writer_log', $message);
                throw new \App\Exceptions\LogicException($e->getMessage());
            }
        }

        return $this->response($resources);
    }
}
