<?php

namespace App\Http\Controllers\Admin;

use App\BulkCommodity;
use App\BulkStorageBoxItem;
use App\BulkWarehouseEntry;
use App\BulkWarehouseEntryBoxItem;
use App\BulkWarehouseStorage;
use App\Exceptions\LogicException;
use App\Helper;
use App\Http\Controllers\Traits\AdminWarehouseEntriesController;
use App\Rules\SnowflakeId;
use App\Services\AsyncTask\AsyncTaskService;
use App\Services\AsyncTask\ExcelWriter\BulkOutboundOrdersExcelWriter;
use App\Services\AsyncTask\ExcelWriter\BulkWarehouseCommoditiesExcelWriter;
use App\Services\BackendTask\BTaskAdminBulkWarehouseEntriesDelete;
use App\Services\ExcelWriter\BulkWarehouseCommodityWriter;
use App\Services\Inventory\StorageManager\StorageManager;
use App\Services\Notify\Feishu;
use App\Services\SnowflakeService;
use App\Warehouse;
use App\WarehousesStorage;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Validator;

class BulkWarehouseEntriesController extends WarehouseEntriesController
{
    use AdminWarehouseEntriesController;

    protected function currentUser()
    {
        return \Auth::guard('admin')->user();
    }

    protected function getResourceModelName()
    {
        return BulkWarehouseEntry::class;
    }

    protected function routeNameSpace()
    {
        return 'admin.bulk-warehouse-entries';
    }


    public function doPutAway(Request $request)
    {
        $id = $request->input('id');
        $res = null;

        /** @var BulkWarehouseEntry|null $entry */
        $entry = $this->findResourceById($id);

        // 是否为转运，转运头程占据转运专用的箱子储位或卡车储位
        /** @var bool|null $isTransport */
        $isTransport = $entry->is_transport ?? null;
        /**
         * 货柜规格，和是否有当前卸柜费的判断和存储移到了清点环节进行
         */
        // 验证上架数据
        Validator::make(
            $request->all(),
            $isTransport ? StorageManager::validateTransportShelvesArray() : array_merge(
                StorageManager::validateShelvesArray(),
                // 新增关于 stocktake_item_id 的验证，此验证只针对小包头程上架
                [
                    'shelves_data.*.stocktake_item_id' => [
                        'required',
                        'min:1',
                        new SnowflakeId('清点详情'),
                    ]
                ]
            ),
            array_merge(
                StorageManager::validateShelvesErrorMessageArray(),
                ($isTransport ?
                    [
                        'shelves_data.*.box_id.required' => '转运上架箱子数据必须填写',
                    ] :
                    [
                        'shelves_data.*.stocktake_item_id.required' => '清点详情字段必须填写',
                    ])
            )
        )->validate();

        // 上架数据
        $shelvesData = $request->input('shelves_data', null);
        if (empty($shelvesData) || !is_array($shelvesData)) {
            return $this->response([], '上架数据不存在，或者格式错误', 400);
        }
        // 上架对应清点单id
        $stockTakeId = $request->input('stocktake_id', null);
        if (empty($stockTakeId)) {
            return $this->response([], '对应清点单数据未传递', 400);
        }

        if (!$entry) {
            return $this->response([], '未找到对应的入库单，请核对', 404);
        }

        // 是否为卡车批次以及实到的卡板数（每个卡板包含多个箱子，每个卡板对应一个卡车储位）
        $isTruck = $entry->is_truck ?? null;
        $arrivedTruckCount = $entry->arrived_truck_count ?? null;
        // 验证上架数据和清点数据是否一致
        StorageManager::validateStockTakeAndPutAwayDataAgree(
            $stockTakeId,
            $shelvesData,
            $isTransport,
            $isTruck,
            $arrivedTruckCount
        );

        /**
         * 货柜规格相关的判断与录入放到了清点环节
         */

        /**
         * 大宗货物独有逻辑，大宗货物不能上架流通区
         */
        StorageManager::tempBulkEntriesPutAwayNotRack($shelvesData);

        // 执行上架操作之前，锁定准备上架的这批储位
        $storageNumberList = collect($shelvesData)->pluck('storage_area', 'container_id')->toArray();
        $storageManager = new StorageManager();
        // 查看 是否有其他管理员正在执行上架操作
        $storageManager->batchStorageIsLock($storageNumberList, $entry->warehouse_id);

        try {
            DB::transaction(function () use (
                &$res,
                $storageManager,
                $storageNumberList,
                $entry,
                $shelvesData,
                $stockTakeId,
                $isTransport
            ) {
                // 进行尝试占用的判断，查看这批上架是否符合规范
                WarehousesStorage::tryHoldJudge($shelvesData, $entry->warehouse_id, $isTransport);
                // 储位排他锁
                $storageManager->exclusiveBatchStorageLock(
                    StorageManager::SOURCE_TYPE_PUTAWAY,
                    $entry->id,
                    BulkWarehouseEntry::class,
                    \auth()->id(),
                    $entry->warehouse_id,
                    $shelvesData,
                    $isTransport,
                );
                $res = $entry->runCharge([$shelvesData, $stockTakeId, $isTransport]);

                // 解除储位锁定
                $storageManager->batchStorageDeleteLock(
                    $storageNumberList,
                    $entry->warehouse_id,
                    StorageManager::SOURCE_TYPE_PUTAWAY
                );
            });
        } catch (\Throwable $e) {
            // 解除储位锁定
            $storageManager->batchStorageDeleteLock(
                $storageNumberList,
                $entry->warehouse_id,
                StorageManager::SOURCE_TYPE_PUTAWAY
            );
            // 记录下系统级异常错误信息
            if ($e instanceof Exception) {
                Helper::writeLog(
                    'bulk_warehouse_3_0_error_info',
                    json_encode(['大宗头程上架异常', $e->getMessage(), $e->getTraceAsString()])
                );
            }
            throw $e;
        }
//
//        if ($entry->is_transport) {
//            $stockTakeBoxes = $stockTake->boxes;
//            $boxItems = BulkWarehouseEntryBoxItem::select(['id', 'count', 'commodity_id', 'box_id'])
//                ->whereIn('box_id', $stockTakeBoxes->pluck('box_id')->toArray())
//                ->get()
//                ->toArray();
//            /** @var BulkWarehouseEntry $entry */
//            $entry = $stockTakeBoxes->first()->box->entry;
//            try {
//                $labels = $entry->runCharge([
//                    $boxItems,
//                    $stockTake->container_standard,
//                    $entry->is_truck,
//                    $entry->arrived_truck_count,
//                    $entry->is_transport,
//                    $stockTake->has_live_unloading_charge,
//                    $stockTake
//                ]);
//            } catch (\Exception $exception) {
//                if (!$exception instanceof LogicException && !$exception instanceof InventoryException) {
//                    Helper::writeLog('put_away', Helper::exceptionMsg($exception));
//                }
//                throw new LogicException($exception->getMessage());
//            }
//            return $this->response($labels);
//        } else {
//            $boxItems = [];
//            foreach ($stockTake->items as $item) {
//                // 1储位1箱子1商品
//                $boxItems[] = [
//                    'commodity_id' => $item->commodity_id,
//                    'count' => $item->count,
//                    'box_id' => $item->box_id
//                ];
//            }
//            try {
//                $labels = $entry->runCharge([
//                    $boxItems,
//                    $stockTake->container_standard,
//                    $entry->is_truck,
//                    $entry->arrived_truck_count,
//                    $entry->is_transport,
//                    $stockTake->has_live_unloading_charge,
//                    $stockTake
//                ]);
//            } catch (\Exception $exception) {
//                if (!$exception instanceof LogicException && !$exception instanceof InventoryException) {
//                    Helper::writeLog('put_away', Helper::exceptionMsg($exception));
//                }
//                throw new LogicException($exception->getMessage());
//            }
//            return $this->response($labels);
//        }

        return $this->response($res);
    }

    // 货物清点
    public function itemsCheck(Request $request, $id)
    {
        $entry = $this->findResourceById($id);
        if ($request->isMethod('post')) {
            $arrive = $request->json();

            \DB::transaction(function () use ($arrive, $entry) {
                foreach ($arrive as $key => $item) {
                    $boxItem = BulkWarehouseEntryBoxItem::find($key);
                    $boxItem->real_count = $item;
                    $boxItem->save();
                }
                $entry->count_status = 2;
                $entry->save();
            });

            return $this->response(['redirect' => '/admin/bulk-warehouse-entries?state=on_shelves'], '清点完成');
        } else {
            if (is_null($entry)) {
                return $this->response([], '未找到对应的入库单，请核对', 404);
            }

            $items = $entry->items()->with('commodity')->with('box.entry')->whereHas('box', function ($query) {
                return $query;
            })->whereHas('commodity', function ($query) {
                return $query;
            })->orderBy('id')->get();

            return $this->response(compact('warehouseEntry', 'items'));
        }
    }

    public function spreadBatchDelete(Request $request)
    {
        //只有某些状态的订单可以作废。
        $currentState = $request->input('state');
        if (!$currentState || !in_array($currentState, BulkWarehouseEntry::adminCanDeleteStates())) {
            throw new LogicException('请先选择合适的状态。');
        } else {
            return $this->spreadBatchCommonDeal($request, $currentState, BTaskAdminBulkWarehouseEntriesDelete::class);
        }
    }


    // 查询大宗库存
    public function warehouseCommodities(Request $request)
    {
        $this->validate($request, [
            'userId' => 'integer',
        ]);
        $multiSkuOrBarCode = $request->input('multiSkuOrBarCode');
        $categoryId = $request->input('categoryId');
        $name = $request->input('name');
        $isEnabled = $request->input('isEnabled');
        $warehouseId = $request->inputValueEmptyDefault('warehouseId', BulkCommodity::currentWarehouse());
        $exportExcel = $request->input('exportExcel', false);
        $userId = $request->input('userId');

        $storageArea = $request->input('storageArea');
        $containerId = $request->input('containerId');
        $orderBy = $request->input('orderBy', 'id');
        $orderDir = $request->input('orderDir', 'asc');

        $commodityQuery = BulkCommodity::query()
            ->leftJoin('v2_commodity_warehouses', function ($join) use ($warehouseId) {
                $join->on('v2_commodity_warehouses.commodity_id', '=', 'v2_commodities.id')
                    ->where('v2_commodity_warehouses.warehouse_id', $warehouseId)
                    ->whereNull('v2_commodities.deleted_at')
                    ->whereIn('v2_commodity_warehouses.data_type', ['bulk_commodity']);
            })->select([
                "v2_commodities.id",
                "v2_commodities.SKU",
                "v2_commodities.declareChineseName",
                "v2_commodities.declareEnglishName",
                "v2_commodities.barCode",
                "v2_commodities.user_id",
                "v2_commodity_warehouses.sorting_count"
            ]);

        // 查询储位时，因为需要返回库存总数，不能直接JOIN查询，所以需要先查询出commodity_id，再做库存总数查询
        $queryCommodityIds = [];
        if ($containerId && $storageArea) {
            $tmpIds = BulkStorageBoxItem::query() /** @phpstan-ignore-line */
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
            $tmpIds = BulkStorageBoxItem::query() /** @phpstan-ignore-line */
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
            $tmpIds = BulkStorageBoxItem::query() /** @phpstan-ignore-line */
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
            $commodityQuery->whereIn('v2_commodities.id', $queryCommodityIds);
        } elseif ($containerId || $storageArea) {
            // 指定储位信息，没有查到储位，也就没有产品数据，返回空
            return $this->response(['data' => ['data' => [],'total' => 0]]);
        }

        // 如果 order_by 在 ['in_stock_count', 'bulk_warehouse_entry', 'from_commodity', 'return_plan_entry'] 中，则按照对应库存数量排序
        if (in_array($orderBy, ['in_stock_count', 'bulk_warehouse_entry', 'from_commodity', 'return_plan_entry'])) {
            $commodityQuery = $commodityQuery
                ->leftJoin('v2_warehouses_storage_box_commodities', function ($join) use ($orderBy, $warehouseId) {
                    $whereSource = "";
                    if ($orderBy != 'in_stock_count') {
                        $whereSource = "and v2_warehouses_storage_box_commodities.source = '$orderBy'";
                    }
                    $whereRaw = "v2_warehouses_storage_box_commodities.box_id in (
                    select id from v2_warehouses_storage_boxes where container_id in (
                        select id from v2_warehouses_storages where warehouse_id = $warehouseId
                    )
                )
                $whereSource";

                    $join->on('v2_warehouses_storage_box_commodities.commodity_id', '=', 'v2_commodities.id')
                    ->where("v2_warehouses_storage_box_commodities.deleted_at", null)
                    ->where("v2_warehouses_storage_box_commodities.mounted_count", ">", 0)
                    ->whereRaw($whereRaw);
                });
            $orderRaw = "sum(v2_warehouses_storage_box_commodities.mounted_count) $orderDir";
            $orderRaw .= $orderDir == "desc" ? " nulls last" : " nulls first"; # 正确处理 null 值的顺序
            $commodityQuery = $commodityQuery->groupBy(['v2_commodities.id', 'v2_commodity_warehouses.sorting_count'])
                ->orderByRaw($orderRaw)->orderBy('id');
        }

        $commodityQuery
            ->when($isEnabled, function ($query, $isEnabled) {
                return $query->where('state', $isEnabled === 'true' ? 'enabled' : 'disabled');
            })
            ->when($userId, function ($query, $userId) {
                return $query->where('v2_commodities.user_id', $userId);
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
        $countGroupByType = BulkWarehouseStorage::getCountGroupByType($commodityIds, $warehouseId);

        // 获取产品的流通区、密集区储位信息
        $rackContainers = BulkWarehouseStorage::where('warehouse_id', $warehouseId)
            ->where('storage_area', Warehouse::AREA_RACK)
            ->whereIn('commodity_id', $commodityIds)
            ->get()->mapWithKeys(function ($item) {
                return [$item->commodity_id => $item];
            })->toArray();
        $stackContainers = BulkWarehouseStorage::where('warehouse_id', $warehouseId)
            ->where('storage_area', Warehouse::AREA_STACK)
            ->whereIn('commodity_id', $commodityIds)
            ->get()->mapWithKeys(function ($item) {
                return [$item->commodity_id => $item];
            })->toArray();

        /** @var BulkCommodity $info */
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
        }

        if ($exportExcel) {
            /** @var Warehouse $warehouse */
            $warehouse = Warehouse::query()->find($warehouseId);
            //创建任务
            $user = Auth::guard('admin')->user();
            $dataRedis['list'] = (new BulkWarehouseCommodityWriter(
                [
                    'resources'     => $resources,
                    'warehouseId'   => $warehouseId,
                    'warehouseCode' => $warehouse->code
                ],
                BulkWarehouseCommoditiesExcelWriter::$name
            ))->toDataArray();
            try {
                $makeData = BulkWarehouseCommoditiesExcelWriter::makeNew(
                    [SnowflakeService::getInstance()->snowflake->id()],
                    $user,
                    [
                        'taskHash'    => [
                            'multiSkuOrBarCode' => $multiSkuOrBarCode,
                            'categoryId'        => $categoryId,
                            'name'              => $name,
                            'isEnabled'         => $isEnabled,
                            'warehouseId'       => $warehouseId,
                            'userId'            => $userId,
                            'storageArea'       => $storageArea,
                            'containerId'       => $containerId,
                            'perPage'           => $containerId,
                            'orderBy'           => $orderBy,
                            'orderDir'          => $orderDir,
                        ],
                        'concurrency' => BulkWarehouseCommoditiesExcelWriter::$concurrency
                    ]
                );
                $dataRedis['id'] = $makeData->getModelId();
                $dataRedis['exportName'] = $warehouse->code .
                    '-' . $userId . '-' . BulkWarehouseCommoditiesExcelWriter::$name;
                // 抛入异步服务处理excel导出
                $res = (new AsyncTaskService())
                    ->redisLPush(BulkWarehouseCommoditiesExcelWriter::TYPE, $dataRedis);
                return $this->response([
                    'res' => $res,
                    'task_name' => $dataRedis['exportName'],
                    'id' => $makeData->getModelId()]);
            } catch (LogicException | Exception $e) {
                $message = $e->getMessage();
                $traceText = $e->getTraceAsString();
                Feishu::sendNotifyText(
                    BulkWarehouseCommoditiesExcelWriter::$name . "异常信息 {$message}，trace：" . str_limit($traceText, 1000),
                    Feishu::LEVEL_WARN,
                    [
                        Feishu::TAG_WATERMARK,
                        Feishu::TAG_OUTBOUND_ORDER
                    ]
                );
                Helper::writeLog(BulkWarehouseCommoditiesExcelWriter::TYPE, $message);
                throw new LogicException($e->getMessage());
            }
        }

        return $this->response($resources);
    }

    /**
     * 大宗商品库存批次信息
     * @return \Illuminate\Http\JsonResponse
     * @author wuhuaji
     */
    public function batch($id, Request $request)
    {
        if (empty($id)) {
            return $this->response([], '商品ID必传', 400);
        }

        $warehouseId = $request->inputValueEmptyDefault('warehouseId', BulkCommodity::currentWarehouse());

        $resources = BulkStorageBoxItem::query() /** @phpstan-ignore-line */
            ->with([
                'box',
                'box.container',
            ])
            ->where('commodity_id', $id)
            // 根据关联到的 bulk_storage_boxes 及 bulk_warehouse_storages 表的 warehouse_id 来筛选
            ->whereHas('box', function ($query) use ($warehouseId) {
                $query->whereHas('container', function ($query) use ($warehouseId) {
                    $query->where('warehouse_id', $warehouseId);
                });
            })
            ->paginate(request('perPage', 20));

        foreach ($resources as $item) {
            // 计算库龄
            $item->storage_age = $item->putOnDays();
            $item->join_container_id = $item->box->container->join_container_id;
        }

        return $this->response($resources);
    }

    // 入库单详情
    public function countDetail(Request $request, $id)
    {
        $warehouseEntry = $this->findResourceById($id);
        if (!$warehouseEntry) {
            return $this->response([], '未找到对应的入库单，请核对', 400);
        }

        if ($warehouseEntry->is_transport) {
            $items = $warehouseEntry->items()->with('commodity')->with('box.entry')->whereHas('box', function ($query) {
                return $query;
            })->whereHas('commodity', function ($query) {
                return $query;
            })->orderBy('id')->get();

            return $this->response($items);
        }

        // 非转运产品整合显示，现在没有箱子的概念了，都是选择产品清点上架的
        $data = [];

        if (isset($warehouseEntry->items)) {
            $items = $warehouseEntry->items;

            foreach ($items as $item) {
                if (isset($data[$item->barCode])) {
                    $data[$item->barCode]['count'] = $data[$item->barCode]['count'] + $item->count;
                    $data[$item->barCode]['mounted_count'] =
                        $data[$item->barCode]['mounted_count'] + $item->mounted_count;
                    $data[$item->barCode]['real_count'] = $data[$item->barCode]['real_count'] + $item->real_count;
                    $data[$item->barCode]['unqualified_count'] =
                        $data[$item->barCode]['unqualified_count'] + $item->unqualified_count;
                } else {
                    $row['count'] = $item->count;
                    $row['mounted_count'] = $item->mounted_count;
                    $row['real_count'] = $item->real_count;
                    $row['unqualified_count'] = $item->unqualified_count;
                    $row['put_on_at'] = '';
                    $row['commodity'] = [
                        'barCode' => $item->barCode,
                        'SKU' => $item->SKU,
                        'declareChineseName' => $item->declareChineseName,
                        'declareEnglishName' => $item->declareEnglishName,
                    ];

                    // 获取上架情况
                    $info = BulkStorageBoxItem::where("warehouse_id", $warehouseEntry->warehouse_id ?? 0)
                        ->where("user_id", $warehouseEntry->user_id ?? 0)
                        ->where("commodity_id", $item->commodity_id)
                        ->first();

                    if ($info) {
                        $row['put_on_at'] = $info->put_on_at;
                    }

                    $data[$item->barCode] = $row;
                }
            }
        }
        return $this->response(array_values($data));
    }
}
