<?php

namespace App\Http\Controllers\Traits;

use App\Commodity;
use App\CommodityWarehouse;
use App\Helper;
use App\InboundOrder;
use App\InboundOrderBox;
use App\InboundOrderBoxItem;
use App\InventoryLog;
use App\OutboundOrder;
use App\Services\Business\AsyncTask\AsyncTaskService;
use App\Services\Business\AsyncTask\ExcelWriter\Manager\Client\Warehouse\WarehouseCommoditiesClientExcelWriter;
use App\Services\Business\AsyncTask\ExcelWriter\Manager\Host\Warehouse\WarehouseCommoditiesExcelWriter;
use App\Services\Business\AsyncTask\ExcelWriter\Service\Warehouse\WarehouseCommodityHostWriter;
use App\Services\Business\AsyncTask\ExcelWriter\Service\Warehouse\WarehouseCommodityWriter;
use App\Services\Global\SnowflakeService;
use App\Services\Internal\Notify\Feishu;
use App\Warehouse;
use App\WarehouseStorage;
use App\WarehouseStorageBox;
use App\WarehouseStorageBoxCommodity;
use Exception;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use LogicException;

trait WarehouseCommoditiesTrait
{
    use ResponseJSON;

    /**
     * 大宗小包合并，新库存列表接口
     * @param $request
     * @param array $params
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
        // 非导出Excel请求用排序
        $orderBy = !$exportExcel ? $request->input('orderBy', 'id') : 'id';
        $orderDir = !$exportExcel ?  $request->input('orderDir', 'asc') : 'asc';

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
            if ($exportExcel) {
                throw new \App\Exceptions\LogicException(Helper::trans('robot-putaway-jobs.get-job.not-found'));
            }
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
                    $query->where('declareChineseName', 'like', '%' . $name . '%')
                        ->orWhere('declareEnglishName', 'like', '%' . $name . '%');
                });
            });

        if ($exportExcel) {
            $ids = $request->input('ids', null);
            if ($ids) {
                $commodityQuery->whereIn('commodities.id', explode(',', $ids));
            }
            if ($request->input('getIds') === true) { // 获取 IDS 用于大批量产品导出
                return $commodityQuery;
            } elseif (!$request->input('getExportList') && !$request->input('getIds')) {
                /** @var Warehouse $warehouse */
                $warehouse = Warehouse::query()->find($warehouseId);
                if ($isUser) {
                    try {
                        $filename = WarehouseCommoditiesClientExcelWriter::getExcelName($userId, $warehouse->code);
                        $params = array_merge($request->all(), [
                            'UserId' => Auth::user()->id,
                            'WarehouseId' => $warehouseId,
                            'orderBy' => $orderBy,
                            'orderDir' => $orderDir,
                        ]);
                        $makeData = WarehouseCommoditiesClientExcelWriter::makeNew(
                            [SnowflakeService::getInstance()->snowflake->id()],
                            Auth::user(),
                            [
                                'taskHash' => $params,
                                'concurrency' => WarehouseCommoditiesClientExcelWriter::$concurrency
                            ],
                            $startTime
                        );
                        $dataRedis['id'] = $makeData->getModelId();
                        $dataRedis['params'] = $params;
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
                        // @codingStandardsIgnoreLine
                            WarehouseCommoditiesClientExcelWriter::$name . "异常信息 {$message}",
                            Feishu::LEVEL_WARN,
                            [
                                Feishu::TAG_ASYNC,
                            ]
                        );
                        Helper::writeLog(
                            'async_excel_writer_log',
                            WarehouseCommoditiesClientExcelWriter::$name .
                            "异常信息 {$message}，trace：" . str_limit($traceText, 1000)// @codingStandardsIgnoreLine
                        );
                        throw new \App\Exceptions\LogicException(Helper::trans('exceptions.common.message', ['message' => $e->getMessage()]));
                    }
                }
                $user = Auth::guard('admin')->user();
                try {
                    $filename = WarehouseCommoditiesExcelWriter::getExcelName($user->id, $warehouse->code);
                    $params = array_merge($request->all(), [
                        'AdminUserId' => $user->id,
                        'WarehouseId' => $warehouseId,
                        'orderBy' => $orderBy,
                        'orderDir' => $orderDir,
                    ]);
                    $makeData = WarehouseCommoditiesExcelWriter::makeNew(
                        [SnowflakeService::getInstance()->snowflake->id()],
                        $user,
                        [
                            'taskHash' => $params,
                            'concurrency' => WarehouseCommoditiesExcelWriter::$concurrency
                        ],
                        $startTime
                    );
                    $dataRedis['id'] = $makeData->getModelId();
                    $dataRedis['params'] = $params;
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
                    // @codingStandardsIgnoreLine
                        WarehouseCommoditiesExcelWriter::$name . "异常信息 {$message}",
                        Feishu::LEVEL_WARN,
                        [
                            Feishu::TAG_ASYNC,
                        ]
                    );
                    Helper::writeLog(
                        'async_excel_writer_log',
                        // @codingStandardsIgnoreLine
                        WarehouseCommoditiesExcelWriter::$name . "异常信息 {$message}，trace：" . str_limit($traceText, 1000)
                    );
                    throw new \App\Exceptions\LogicException(Helper::trans('exceptions.common.message', ['message' => $e->getMessage()]));
                }
            } else {
                $resources = $commodityQuery->get();
            }
        } else {
            $resources = $commodityQuery->paginate(request('perPage', 20));
        }

        $commodityIds = $resources->pluck('id')->toArray();
        $countGroupByType = WarehouseStorage::getCountGroupByType($commodityIds, $warehouseId);

        // 计算在途的产品数量
        $entryTable = (new InboundOrder())->getTable();
        $entryBoxesTable = (new InboundOrderBox())->getTable();
        $entryBoxItemsTable = (new InboundOrderBoxItem())->getTable();
        $shippingCountsQuery = DB::table($entryTable)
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
            ->get();
        $shippingCounts = $shippingCountsQuery->mapWithKeys(function ($item) {
            return [$item->commodity_id => $item->shipping_count];
        })->toArray();

        //-------------全局中心缓存处理
        //组装出所有全局中心缓存对应KEY
        $warehouseUserCommodityIds = [];
        foreach ($commodityIds as $commodityId) {
            $warehouseUserCommodity = [
                'commodity_id' => $commodityId,
                'warehouse_id' => $warehouseId,
            ];
            if ($isUser) {
                $warehouseUserCommodity['user_id'] = $userId;
            }
            $warehouseUserCommodityIds[] = $warehouseUserCommodity;
        }
        //数据库真实可用库存数据组装
        $modelResultCollection = collect([]);
        $shippingCountsQuery->map(function ($item) use ($modelResultCollection, $warehouseId) {
            $item->warehouse_id = $warehouseId;
            $modelResultCollection->push((object)collect((array)$item)->toArray());
        });
        //全局中心缓存可用库存和数据库数据对比
        InboundOrder::shippingCountCompare($warehouseUserCommodityIds, $modelResultCollection, true);
        //-------------全局中心缓存处理结束

        // 计算 need_count，包括小包出库单和大宗非转运出库单的需求总数
        $needCounts = [];
        //按20来切分，分批查询。
        collect($commodityIds)->chunk(20)->each(function ($chunkIds) use ($warehouseId, $isUser, $userId, &$needCounts) {
            $tmpNeedCounts = DB::table('outbound_orders')
                ->join('order_items', function ($join) {
                    $join->on('outbound_orders.id', '=', 'order_items.orderable_id')
                        ->whereIn('order_items.orderable_type', [OutboundOrder::class]);
                })
                ->whereNull('outbound_orders.deleted_at')
                ->whereNull('order_items.deleted_at')
                ->where('outbound_orders.warehouse_id', $warehouseId)
                ->whereIn('outbound_orders.state', [
                    OutboundOrder::STATE_WAITING_FOR_SORT,
                    OutboundOrder::STATE_SORTING,
                    OutboundOrder::STATE_SORTED,
                    OutboundOrder::STATE_UNCHARGED,
                    OutboundOrder::STATE_WAITING_FOR_SHIP,
                    OutboundOrder::STATE_WAITING_FOR_SUB_BOX,
                    OutboundOrder::STATE_WAITING_FOR_CONFIRM_SUB_BOX,
                    OutboundOrder::STATE_WAITING_FOR_TRACKING,
                    OutboundOrder::STATE_WAITING_FOR_PACKING_SLIP,
                ])
                ->where('is_transport', false)
                ->whereIn('order_items.commodity_id', $chunkIds)
                ->when($isUser, function ($query) use ($userId) {
                    return $query->where('outbound_orders.user_id', $userId);
                })
                ->select(
                    'order_items.commodity_id',
                    DB::raw('SUM(order_items.count) as need_count')
                )
                ->groupBy('order_items.commodity_id')
                ->get()
                ->mapWithKeys(function ($item) {
                    return [$item->commodity_id => $item->need_count];
                })
                ->toArray();
            $needCounts = $needCounts + $tmpNeedCounts;
        });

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
            if ($request->input('getExportList') === true) { // 获取导出信息
                $data = ['resources' => $resources, 'warehouseId' => $warehouseId, 'warehouseCode' => $warehouse->code];
                if ($isUser) {
                    // @codingStandardsIgnoreLine
                    return (new WarehouseCommodityHostWriter($data, '库存导出'))->toDataArray();
                } else {
                    // @codingStandardsIgnoreLine
                    return (new WarehouseCommodityWriter($data, '库存导出'))->toDataArray();
                }
            }
        }

        return $this->response($resources);
    }
}
