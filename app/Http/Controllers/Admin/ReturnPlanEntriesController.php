<?php

/**
 * Created by PhpStorm.
 * User: iannil
 * Date: 2017/8/20
 * Time: 上午2:46.
 */

namespace App\Http\Controllers\Admin;

use App\BackendTask;
use App\Commodity;
use App\Exceptions\LogicException;
use App\Helper;
use App\Http\Requests\Admin\OrderItem\PutAwayShelvesRequest;
use App\Http\Requests\Admin\ReturnPlanEntryController\DestroyRequest;
use App\Http\Requests\Admin\ReturnPlanEntryController\ListRequest;
use App\Http\Requests\Admin\ReturnPlanEntryController\PrintLabelRequest;
use App\Http\Requests\Admin\ReturnPlanEntryController\SearchBoxRequest;
use App\Http\Requests\Admin\ReturnPlanEntryController\ShowBoxRequest;
use App\InboundOrderStocktake;
use App\InboundOrderStocktakeItem;
use App\InventoryLog;
use App\Jobs\Kafka\AdminImagesToPdf;
use App\PutawayWarehouseStorageBatch;
use App\ReturnPlanEntry;
use App\ReturnPlanEntryBox;
use App\Services\Business\AsyncTask\AsyncTaskService;
use App\Services\Business\AsyncTask\ExcelWriter\Manager\Host\Return\ReturnPlanEntriesHostExcelWriter;
use App\Services\Business\AsyncTask\ExcelWriter\Service\Return\ReturnPlanEntryWriter;
use App\Services\Business\BackendTask\BTaskAdminImagesToPdf;
use App\Services\Business\Inventory\StorageManager\StorageManager;
use App\Services\Global\SnowflakeService;
use App\Services\Global\Validation\WarehouseAcl;
use App\Services\Internal\Notify\Feishu;
use App\Warehouse;
use App\WarehouseStorage;
use App\WarehouseStorageBox;
use Carbon\Carbon;
use Exception;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

// @codingStandardsIgnoreStart
class ReturnPlanEntriesController extends BaseController
{
    /**
     * @throws LogicException
     * @throws ValidationException
     */
    public function list(ListRequest $request)
    {
        $this->validate($request, [
            'queryUserId' => [
                'nullable',
                'integer',
            ],
        ]);
        $queryUserId = $request->input('queryUserId');
        $queryState = $request->input('state');
        $queryDateRange = $request->input('queryDateRange');
        $multiOrderIdOrTrackingNo = $request->input('multiOrderIdOrTrackingNo');
        $sku = $request->input('SKU');
        $warehouseId = $request->inputValueEmptyDefault('warehouseId', Commodity::currentWarehouse());

        // 精准查询移除时间限制
        $removeTime = false;

        // 默认时间查询范围：最近三个月
        $fromDate = Carbon::now()->subMonths(3)->startOfDay();
        $toDate = Carbon::now()->endOfDay();

        $exportExcel = $request->input('exportExcel', false);
        $ids = $request->input('ids', null);
        $ordersQuery = ReturnPlanEntry::query()
            ->orderBy('created_at', 'desc')
            ->excludeImporting();

        if (!$exportExcel || ($exportExcel && !$ids)) {
            $ordersQuery->where('warehouse_id', $warehouseId);
        }

        if ($multiOrderIdOrTrackingNo) {
            $multiOrderIdOrTrackingNo = \explode(',', $multiOrderIdOrTrackingNo);
            $ordersQuery->where(function (Builder $query) use ($multiOrderIdOrTrackingNo) {
                $query->whereHas('boxes', function (Builder $_query) use ($multiOrderIdOrTrackingNo) {
                    return $_query->whereIn('trackingNumber', $multiOrderIdOrTrackingNo);
                })
                    ->orWhereIn('entryId', $multiOrderIdOrTrackingNo);
            });
            // 根据订单ID/跟踪号查询，属于精确查询，不用限制时间了
            $removeTime = true;
        }

        if ($sku) {
            $ordersQuery->whereHas('items', function (Builder $query) use ($sku) {
                $query->whereHas('commodity', function (Builder $_query) use ($sku) {
                    $_query->where('SKU', $sku);
                });
            });
            $removeTime = true;
        }

        if ($queryUserId) {
            $ordersQuery->where('user_id', $queryUserId);
        }

        if ($queryDateRange) {
            [$startDate, $endDate] = explode(' - ', $queryDateRange);
            $fromDate = Carbon::parse($startDate)->startOfDay();
            $toDate = Carbon::parse($endDate)->endOfDay();

            // 限制最大查询范围为3个月
            if ($fromDate->copy()->endOfDay()->diffInMonths($toDate) > 3) {
                throw new LogicException(Helper::trans('return-plan-entries.list.time-range-exceeded'));
            }
        }

        if ($queryState) {
            if ($queryState == ReturnPlanEntry::SHOW_STATE_DELETED) {
                $ordersQuery->withTrashed()->whereNotNull('deleted_at');
            } else {
                $ordersQuery->where('state', $queryState);
            }
        }

        // 如果不是精准查询，则应用时间范围限制
        if (!$removeTime) {
            $ordersQuery->whereBetween('created_at', [$fromDate, $toDate]);
        }

        if ($exportExcel) {
            $startTime = date('Y-m-d H:i:s', time());
            if ($ids) {
                $ordersQuery->whereIn('id', explode(',', $ids));
            }
            //创建任务
            $user = Auth::guard('admin')->user();
            $list = $ordersQuery->with('warehouse')->get();
            /** @var Warehouse $warehouse */
            $warehouse = Warehouse::query()->find($warehouseId);
            $dataRedis['list'] = (new ReturnPlanEntryWriter(
                $list,
                ReturnPlanEntriesHostExcelWriter::getExcelName($queryUserId ?: $user->id, $warehouse->code)
            ))->toDataArray();
            try {
                $makeData = ReturnPlanEntriesHostExcelWriter::makeNew(
                    [SnowflakeService::getInstance()->snowflake->id()],
                    $user,
                    [
                        'taskHash' => [
                            'queryUserId' => $queryUserId,
                            'queryState' => $queryState,
                            'queryDateRange' => $queryDateRange,
                            'multiOrderIdOrTrackingNo' => $multiOrderIdOrTrackingNo,
                            'warehouseId' => $warehouseId,
                            'ids' => $ids,
                        ],
                    ],
                    $startTime
                );
                $dataRedis['id'] = $makeData->getModelId();
                $dataRedis['exportName'] = ReturnPlanEntriesHostExcelWriter::getExcelName(
                    $queryUserId ?: $user->id,
                    $warehouse->code
                );
                $res = (new AsyncTaskService())
                    ->redisLPush(ReturnPlanEntriesHostExcelWriter::TYPE, $dataRedis);
                return $this->response([
                    'res' => $res,
                    'taskName' => $dataRedis['exportName'],
                    'id' => $makeData->getModelId()]);
            } catch (LogicException | Exception $e) {
                $message = $e->getMessage();
                $traceText = $e->getTraceAsString();
                Feishu::sendNotifyText(
                    ReturnPlanEntriesHostExcelWriter::$name . "异常信息 {$message}，trace：" . str_limit($traceText, 1000),
                    Feishu::LEVEL_WARN
                );
                Helper::writeLog('async_excel_writer_log', $message);
                throw new LogicException(Helper::trans('exceptions.common.message', ['message' => $e->getMessage()]));
            }
        }

        $orders = $ordersQuery->paginate(request('perPage', 20));

        return $this->response($orders);
    }

    public function search(SearchBoxRequest $request)
    {
        // 原始 tracking
        $tracking = $request->input('query1');
        $formatedTrackings = Helper::formatTracking($tracking);

        // 若所有条件都不匹配，则验证失败
        if (!$formatedTrackings['result']) {
            throw new LogicException(Helper::trans('geometry-externally.upload-post.tracking-invalid'), 422);
        }

        // 扫描进来的原始Tracking
        $query1 = $formatedTrackings['originalTrackingNo'];
        // 使用tracking规范自动调整的Tracking
        $query2 = $formatedTrackings['formatedTrackingNo'];
        $query3 = $formatedTrackings['extra'] ?? '';

        if (strlen($query1) >= 34 && strlen($query3) < 1) {
            return $this->response([], Helper::trans("return-plan-entry.search-box.query3-required"), 422);
        }

        $box = ReturnPlanEntryBox::with([
            'entry',
            'items.commodity'
        ])
            ->whereHas('entry')
            ->where(function ($query) use ($query1, $query2, $query3) {
                $query->where('trackingNumber', $query1)
                    ->orWhere('trackingNumber', $query2);
                if (strlen($query1) >= 34 && strlen($query3) >= 1) {
                    $query->orWhere('trackingNumber', $query3);
                }
            })
            ->first();

        if (!$box) {
            return $this->response();
        }

        // box所属退仓入库单是否属于当前仓库
        WarehouseAcl::validateOrderWarehouseOwnership($box->entry->warehouse_id);
        $warehouseId = Commodity::currentWarehouse();
        if ($warehouseId != $box->entry->warehouse_id) {
            return $this->response([], Helper::trans('return-plan-entries.search.warehouse-mismatch', [
                'warehouse' => $box->entry->warehouse_id,
                'current' => $warehouseId
            ]), 422);
        }
        return $this->response($box);
    }

    public function putAwayBatchShelves(PutAwayShelvesRequest $request)
    {
        $shelvesData = $request->input('shelves_data');
        $stockTakeId = $request->input('stocktake_id');

        $res = null;
        /** @var string $now */
        $now = Carbon::now();

        Helper::writeLog('return-plan-batch-putaway', '------------------------------------');
        Helper::writeLog(
            'return-plan-batch-putaway',
            '开始准备进行批量上架，清点id：' . $stockTakeId . '，上架数据' . json_encode($shelvesData)
        );

        // 验证上架数据和清点数据是否一致
        // 首先拿取所有的清点数据
        $stockTakeIds = explode(',', $stockTakeId);

        // 拿取所有清点单
        $finishedExitis = InboundOrderStocktake::query()
            ->whereIn('id', $stockTakeIds)
            ->where('status', InboundOrderStocktake::STATUS_FINISHED)
            ->first();
        if ($finishedExitis) {
            Helper::writeLog(
                'return-plan-batch-putaway',
                '需要上架的清点单已经有部分上架了，请查询后继续上架，清点单ID' . $finishedExitis->id
            );
                throw new LogicException(Helper::trans('return-plan-entries.put-away-batch-shelves.partially-put-away'));
        }

        // 拿取所有清点数据
        $stockTakeItems = InboundOrderStocktakeItem::query()
//            ->with(['returnBox'])
            ->whereIn('stocktake_id', $stockTakeIds)
            ->get()
            ->keyBy('id');
        if ($stockTakeItems->pluck('warehouse_id')->unique()->count() > 1) {
                throw new LogicException(Helper::trans('return-plan-entries.put-away-batch-shelves.different-warehouses'));
        }
        // 拿取下仓库id
        $warehouseId = $stockTakeItems->first()->warehouse_id;

        // 将所有商品数据汇总来进行数量的比对，主要是查看清点数量和上架数量是否一致.
        $queryStockTakeItems = collect($stockTakeItems->toArray());
        $stockTakeCommodityCount = $queryStockTakeItems->groupBy('commodity_id')->map(function ($items) {
            $first = $items->first();
            $first['count'] = $items->sum('count');
            return $first;
        })->values()->keyBy('commodity_id');

        collect($shelvesData)->groupBy('commodity_id')->map(function ($items) {
            $first = $items->first();
            $first['count'] = $items->sum('count');
            return $first;
        })->values()->each(function ($item) use ($stockTakeCommodityCount) {
            $commodity_id = $item['commodity_id'];
            if ($item['count'] != $stockTakeCommodityCount[$commodity_id]['count']) {
                throw new LogicException(Helper::trans('return-plan-entries.put-away-batch-shelves.count-mismatch'));
            }
        });

        $storageManager = new StorageManager();
        $storageNumberList = $storageManager->getPutAwayContainerAndArea($shelvesData);

        // 查看 是否有其他管理员正在执行上架操作
        $storageManager->batchStorageIsLock($storageNumberList, $warehouseId);

        // 固化下清点数据，接下来的每次上架都要来这个池子里面来找能够有数量上架的商品，
        $stockTakeItemsArray = $stockTakeItems->toArray();

        // 执行上架
        // 每个循环的count就是可上架的数量，执行上架之后，减少count
        $index = 0;
        foreach ($shelvesData as $data) {
            $index++;
            Helper::writeLog('return-plan-batch-putaway', '第' . $index . '轮上架数据循环，上架data数据：' . json_encode($data));
            // 查看下要上架哪个产品
            $commodityId = $data['commodity_id'];
            // 要上架的数量
            $putCount = $data['count'];
            Helper::writeLog(
                'return-plan-batch-putaway',
                '产品ID：' . $commodityId . '；需要上架的数量：' . $putCount . '；开始进行储位分配'
            );
            // 去清点池子里面找到对应的产品，这里分两种情况，清点池子里面的产品数量够上，那么就整理数据进行上架
            // 如果某一个清点单里面的商品只够上架一部分，那么这一部分就也先上。
            $index2 = 0;
            while (true) {
                $index2++;
                Helper::writeLog('return-plan-batch-putaway', "--|储位分配第{$index2}轮：剩余需要分配的产品数量：{$putCount}");
                // 给需要上架的产品数量上架完，则跳出循环，继续上架下一个产品
                if ($putCount == 0) {
                    break;
                }
                $index3 = 0;
                foreach ($stockTakeItemsArray as $key => $stockTakeItem) {
                    /** @psalm-suppress ParadoxicalCondition */
                    if ($putCount == 0) {
                        break;
                    }
                    if ($commodityId == $stockTakeItem['commodity_id'] && $stockTakeItem['count'] > 0) {
                        $index3++;
                        Helper::writeLog(
                            'return-plan-batch-putaway',
                            "----|清点详情分配第{$index3}轮：，清点详情可分配数量：{$stockTakeItem['count']}，清点详情详细数据：" .
                            json_encode($stockTakeItem)
                        );
                        // 这种情况下，肯定会执行上架操作，所以提前整理上架数据
                        $putShelvesData = [];
                        // 清点id
                        $stockTakeId = $stockTakeItems[$stockTakeItem['id']]->stocktake_id;
                        $returnBox = $stockTakeItems[$stockTakeItem['id']]->returnBox;
                        $entry = $returnBox->entry;
                        $stockTakeItemId = $stockTakeItems[$stockTakeItem['id']]->id;

                        // 此清点单有可上架的商品
                        if ($stockTakeItem['count'] >= $putCount) {
                            $putData = $data;
                            $putData['count'] = $putCount;
                            // 整理上架数据
                            $putShelvesData[] = $putData;

                            // 如果此清点单的数据大于需要上架的数据，那么直接进行上架，减少剩余数量
                            $stockTakeItemsArray[$key]['count'] -= $putCount;
                            // 这个上架数据的数量清零。
                            $putCount = 0;
                            Helper::writeLog(
                                'return-plan-batch-putaway',
                                "----|清点详情分配第{$index3}轮：清点详情数据满足数量要求，剩余上架数量：{$putCount}：整理后的上架数据为：" .
                                json_encode($putData)
                            );
                        } elseif ($stockTakeItem['count'] < $putCount) {
                            // 如果清点单里面的数量小于需要上架的数量，那么也给上了，剩下需要上架的数量从其他地方去找
                            $putData = $data;
                            $putData['count'] = $stockTakeItem['count'];
                            // 整理上架数据
                            $putShelvesData[] = $putData;

                            $putCount -= $stockTakeItem['count'];
                            // 这个清点数据的数量清零。
                            $stockTakeItemsArray[$key]['count'] = 0;
                            Helper::writeLog(
                                'return-plan-batch-putaway',
                                "----|清点详情分配第{$index3}轮：清点详情数据【不满足】数量要求！剩余上架数量：{$putCount}：整理后的上架数据为：" .
                                json_encode($putData)
                            );
                        }
                        DB::transaction(function () use (
                            $storageNumberList,
                            $storageManager,
                            &$res,
                            $now,
                            $warehouseId,
                            $entry,
                            $putShelvesData,
                            $stockTakeId,
                            $stockTakeItemId,
                            $returnBox,
                        ) {
                            $userId = $entry->user_id;

                            // 储位排他锁
                            $storageManager->exclusiveBatchStorageLock(
                                StorageManager::SOURCE_TYPE_RETURN_PLAN_ENTRIES,
                                $entry->id,
                                ReturnPlanEntry::class,
                                \auth()->id(),
                                $warehouseId,
                                $putShelvesData
                            );

                            // 大宗小包合并tag，在这里创建批次记录
                            $storageBatch = new PutawayWarehouseStorageBatch();
                            $storageBatch->user_id = $userId;
                            $storageBatch->warehouse_id = $warehouseId;
                            $storageBatch->source = WarehouseStorage::SOURCE_RETURN_PLAN_ENTRY;
                            $storageBatch->source_id = $entry->id;
                            $storageBatch->put_at = $now;
                            $storageBatch->save();

                            try {
                                // 进行尝试占用的判断，查看这批上架是否符合规范
                                WarehouseStorage::tryHoldJudge($putShelvesData, $warehouseId);
                                foreach ($putShelvesData as $shelves) {
                                    $count = $shelves['count'];
                                    $commodityId = $shelves['commodity_id'];
                                    $storageArea = $shelves['storage_area'];
                                    $maxcount = $shelves['maxcount'];
                                    $containerId = $shelves['container_id'];

                                    /** @var Commodity|null $commodity */
                                    $commodity = Commodity::query()
                                        ->find($commodityId);
                                    if (empty($commodity)) {
                                        throw new LogicException(Helper::trans('return-plan-entries.commodity-not-exist', ['id' => $commodityId]));
                                    }
                                    // 库存变更
                                    /** @psalm-suppress UndefinedPropertyAssignment */
                                    $commodity->transferCount = $count;
                                    $manager = $commodity->getInventoryManager(
                                        InventoryLog::CHANGE_METHOD_RETURN_PLAN_ENTRY
                                    );
                                    $manager->setExternalData(
                                        array_merge(
                                            $shelves,
                                            [
                                                'container_type' => $shelves['container_type'] ??
                                                    Warehouse::CONTAINER_AREA_TYPE_DEFAULT,
                                                'warehouse_id' => $warehouseId,
                                                'stocktake_id' => $stockTakeId,
                                                'storageBatch' => $storageBatch,
                                                'stocktake_item_id' => $stockTakeItemId,
                                                'now' => $now,
                                            ]
                                        )
                                    );
                                    $manager->setMeta($entry->entryId);
                                    $manager->setStorageArea($storageArea); // 设置区域
                                    $manager->setMaxcount($maxcount);  // 最大发货数量
                                    $manager->setContainerId($containerId);  // 储位编号
                                    $manager->doInventory();
                                    $res[] = $manager->result;
                                }

                                // 批量上架这里需要每个tracking都上架之后再进行扣费，
                                // 在每次上架都扣费的话，会产生重复扣费的情况
                                // 这里进行判断，如果箱子的状态改变了，那么则说明已经扣过费了，不需要重复扣费
                                $returnBox->refresh();
                                if ($returnBox->canRunEvent('check')) {
                                    // 状态能够改变说明还未进行扣费，在此进行扣费
                                    $returnBox->performCheck();
                                    $returnBox->charge();
                                }

                                $storageManager->batchStorageDeleteLock(
                                    $storageNumberList,
                                    $warehouseId,
                                    StorageManager::SOURCE_TYPE_RETURN_PLAN_ENTRIES
                                );
                            } catch (\Throwable $e) {
                                // 解除储位锁定
                                $storageManager->batchStorageDeleteLock(
                                    $storageNumberList,
                                    $warehouseId,
                                    StorageManager::SOURCE_TYPE_RETURN_PLAN_ENTRIES
                                );
                                // 记录下系统级异常错误信息
                                if ($e instanceof \Exception) {
                                    Helper::writeLog(
                                        'warehouse_3_0_error_info',
                                        json_encode(['大宗退仓入库批量上架异常', $e->getMessage(), $e->getTraceAsString()])
                                    );
                                }
                                throw $e;
                            }
                        });
                    }
                }
            }
        }
        return $this->response($res);
    }

    public function putAwayShelves(PutAwayShelvesRequest $request)
    {
        $shelvesData = $request->input('shelves_data');
        $stockTakeId = $request->input('stocktake_id');
//        $isInboundFirst = $request->input('isInboundFirst', false);

        // 验证上架数据和清点数据是否一致
        StorageManager::validateStockTakeAndPutAwayDataAgree($stockTakeId, $shelvesData);

        $res = null;
        /** @var string $now */
        $now = Carbon::now();
        // 拿取清点条目
        /** @var InboundOrderStocktake|null $stockTake */
        $stockTake = InboundOrderStocktake::findOrFail($stockTakeId);

        // 如果清点单已经完成，则不允许继续上架
        if ($stockTake->status == InboundOrderStocktake::STATUS_FINISHED) {
            throw new LogicException(Helper::trans('return-plan-entries.put-away-shelves.already-finished'));
        }
        /** @var ReturnPlanEntryBox|null $returnBox */
        $returnBox = $stockTake->items->first()->returnBox;

        // 拿取退仓计划
        /** @var ReturnPlanEntry $entry */
        $entry = $returnBox->entry;
        $warehouseId = $entry->warehouse_id;

        // 执行上架操作之前，锁定准备上架的这批储位
        $storageManager = new StorageManager();
        // 执行上架操作之前，锁定准备上架的这批储位
        $storageNumberList = $storageManager->getPutAwayContainerAndArea($shelvesData);

        // 查看 是否有其他管理员正在执行上架操作
        $storageManager->batchStorageIsLock($storageNumberList, $warehouseId);

        DB::transaction(function () use (
            $shelvesData,
            $storageNumberList,
            $storageManager,
            $stockTakeId,
            &$res,
            $now,
            $warehouseId,
            $entry,
            $returnBox
        ) {
            $userId = $entry->user_id;

            // 储位排他锁
            $storageManager->exclusiveBatchStorageLock(
                StorageManager::SOURCE_TYPE_RETURN_PLAN_ENTRIES,
                $entry->id,
                ReturnPlanEntry::class,
                \auth()->id(),
                $warehouseId,
                $shelvesData
            );

            // 大宗小包合并tag，在这里创建批次记录
            $storageBatch = new PutawayWarehouseStorageBatch();
            $storageBatch->user_id = $userId;
            $storageBatch->warehouse_id = $warehouseId;
            $storageBatch->source = WarehouseStorage::SOURCE_RETURN_PLAN_ENTRY;
            $storageBatch->source_id = $entry->id;
            $storageBatch->put_at = $now;
            $storageBatch->save();

            try {
                // 进行尝试占用的判断，查看这批上架是否符合规范
                WarehouseStorage::tryHoldJudge($shelvesData, $warehouseId);
                foreach ($shelvesData as $shelves) {
                    $count = $shelves['count'];
                    $commodityId = $shelves['commodity_id'];
                    $storageArea = $shelves['storage_area'];
                    $maxcount = $shelves['maxcount'];
                    $containerId = $shelves['container_id'];

                    /** @var Commodity|null $commodity */
                    $commodity = Commodity::query()
                        ->find($commodityId);
                    if (empty($commodity)) {
                        throw new LogicException(Helper::trans('return-plan-entries.commodity-not-exist', ['id' => $commodityId]));
                    }
                    // 库存变更
                    /** @psalm-suppress UndefinedPropertyAssignment */
                    $commodity->transferCount = $count;
                    $manager = $commodity->getInventoryManager(InventoryLog::CHANGE_METHOD_RETURN_PLAN_ENTRY);
                    $manager->setExternalData(
                        array_merge(
                            $shelves,
                            [
                                'container_type' => $shelves['container_type']
                                    ?? Warehouse::CONTAINER_AREA_TYPE_DEFAULT,
                                'warehouse_id' => $warehouseId,
                                'stocktake_id' => $stockTakeId,
                                'storageBatch' => $storageBatch,
                                'stocktake_item_id' => $shelves['stocktake_item_id'] ?? null,
                                'now' => $now,
                            ]
                        )
                    );
                    $manager->setMeta($entry->entryId);
                    $manager->setStorageArea($storageArea); // 设置区域
                    $manager->setMaxcount($maxcount);  // 最大发货数量
                    $manager->setContainerId($containerId);  // 储位编号
                    $manager->doInventory();
                    $res[$shelves['container_id']] = $manager->result;
                }

                // 执行扣费
                // 保存退仓的一些扣费属性
//                $returnBox->is_inbound_first = $isInboundFirst;
//                $returnBox->save();
                // 这里要设置一个储位编号，没有储位编号所以不设置，只执行后面的检查逻辑
                $returnBox->performCheck();
                $returnBox->charge();

                $storageManager->batchStorageDeleteLock(
                    $storageNumberList,
                    $warehouseId,
                    StorageManager::SOURCE_TYPE_RETURN_PLAN_ENTRIES
                );
            } catch (\Throwable $e) {
                // 解除储位锁定
                $storageManager->batchStorageDeleteLock(
                    $storageNumberList,
                    $warehouseId,
                    StorageManager::SOURCE_TYPE_RETURN_PLAN_ENTRIES
                );
                // 记录下系统级异常错误信息
                if ($e instanceof \Exception) {
                    Helper::writeLog(
                        'warehouse_3_0_error_info',
                        json_encode(['大宗退仓入库上架异常', $e->getMessage(), $e->getTraceAsString()])
                    );
                }
                throw $e;
            }
        });

        return $this->response($res);
    }

    public function showBox($boxId, ShowBoxRequest $request)
    {
        $box = ReturnPlanEntryBox::query()
            ->with('items.commodity')
            ->find($boxId);

        if (empty($box)) {
            throw new LogicException(Helper::trans('return-plan-entries.show-box.not-found'));
        }

        return $this->response($box);
    }

    public function destroy($id, DestroyRequest $request)
    {
        $entry = ReturnPlanEntry::query()->find($id);

        if ($entry->state != ReturnPlanEntry::STATE_CHECKED) {
            foreach ($entry->boxes as $box) {
                foreach ($box->items as $item) {
                    $item->delete();
                }
                $box->delete();
            }
            $entry->delete();

            return $this->response([], Helper::trans('return-plan-entries.destroy.delete-success'));
        } else {
            return $this->response([], Helper::trans('return-plan-entries.destroy.already-checked'), 400);
        }
    }

    public function printLabel($id, $type, PrintLabelRequest $request)
    {
        $imageUrls = [];
        $ordreId = null;
        if ($type == 1) {
            /** @var ReturnPlanEntry $order */
            $order = ReturnPlanEntry::find($id);
            $boxes = $order->boxes;
            foreach ($boxes as $box) {
                $imageUrls = array_merge($imageUrls, $order->getSortImage($box));
            }
            $ordreId = $order->id;
        } else {
            $box = WarehouseStorageBox::where('tracking_no', $id)->first();
            $imageUrls = $box->entryBox->entry->getSortImage($box, true);
            $ordreId = $box->entryBox->entry->id;
        }

        $logIDs = json_encode($imageUrls);
        Helper::writeLog('kafka_outbound_label_to_pdf', 'returnPlanEntry printLabel ' . $logIDs . ' | start');

        // 生成任务指纹
        $taskHash = hash('sha256', BTaskAdminImagesToPdf::TYPE . $ordreId);

        // 检查重复任务
        $task = BackendTask::whereJsonContains('params', ['taskHash' => $taskHash])->first();

        //由host选择强制重试 | 如果任务一直卡在300那就不会重新创建一个新的任务 | 直到任务超时结束才会触发重试
        if ($task && $task->status == BackendTask::STATUS_ENDED && $request->input('retry') == $task->id) {
            Helper::writeLog('kafka_outbound_label_to_pdf', 'returnPlanEntry printLabel ' . $logIDs . ' | force retried by host , task id : ' . $task->id);
            $task->delete();
            $task = null;
        }

        if ($task) {
            return $this->response(['task' => $task, 'error' => '']);
        }

        $error = '';
        try {
            // 创建后台任务
            BTaskAdminImagesToPdf::makeNew(
                $imageUrls,
                auth('admin')->user(),
                [
                    'taskHash' => $taskHash,
                    'concurrency' => BTaskAdminImagesToPdf::$concurrency
                ]
            )->trySaveTaskStarted();

            // 分发Kafka消息
            AdminImagesToPdf::dispatch([
                'taskHash' => $taskHash,
                'taskType' => BTaskAdminImagesToPdf::TYPE,
                'apiType' => 'pdf-merge',
                'fileUrls' => $imageUrls,
            ]);

            Helper::writeLog('kafka_outbound_label_to_pdf', 'returnPlanEntry printLabel ' . $logIDs . ' | dispatched');
        } catch (\Exception $e) {
            Helper::writeLog('kafka_outbound_label_to_pdf', 'returnPlanEntry printLabel ' . $logIDs . ' | error: ' . $e->getMessage());
            $error = $e->getMessage();
        }

        return $this->response(['task' => null, 'error' => $error]);
    }
}
// @codingStandardsIgnoreEnd
