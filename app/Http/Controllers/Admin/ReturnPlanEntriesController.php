<?php

/**
 * Created by PhpStorm.
 * User: iannil
 * Date: 2017/8/20
 * Time: 上午2:46.
 */

namespace App\Http\Controllers\Admin;

use App\BulkStorageBox;
use App\BulkWarehouseEntry;
use App\BulkWarehousesPutStorageBatch;
use App\BulkWarehouseStorage;
use App\Exceptions\InventoryException;
use App\Exceptions\LogicException;
use App\Helper;
use App\Http\Requests\Admin\OrderItem\PutAwayShelvesRequest;
use App\ReturnPlanEntry;
use App\ReturnPlanEntryBox;
use App\ReturnPlanEntryError;
use App\BulkWarehouseBox;
use App\BulkCommodity;
use App\Services\Inventory\StorageManager\StorageManager;
use App\Services\WeChatService;
use App\Traits\ImagesToPdf;
use App\Warehouse;
use App\WarehouseEntriesStocktake;
use App\WarehouseEntriesStocktakeItem;
use App\WarehousesStorage;
use App\WxUser;
use App\InventoryLog;
use App\Services\ExcelWriter\ReturnPlanEntryWriter;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use stdClass;

class ReturnPlanEntriesController extends BaseController
{
    use ImagesToPdf;

    public function list(Request $request)
    {
        $this->validate($request, [
            'queryUserId' => 'integer',
        ]);
        $queryUserId = $request->input('queryUserId');
        $queryState = $request->input('state');
        $queryDateRange = $request->input('queryDateRange');
        $multiOrderIdOrTrackingNo = $request->input('multiOrderIdOrTrackingNo');
        $warehouseId = $request->inputValueEmptyDefault('warehouseId', BulkCommodity::currentWarehouse());

        $exportExcel = $request->input('exportExcel', false);
        $ids = $request->input('ids', null);

        $ordersQuery = ReturnPlanEntry::query()
            ->orderBy('created_at', 'desc');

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
        }

        if ($queryUserId) {
            $ordersQuery->where('user_id', $queryUserId);
        }

        if ($queryState) {
            if ($queryState == ReturnPlanEntry::SHOW_STATE_DELETED) {
                $ordersQuery->withTrashed()->whereNotNull('deleted_at');
            } else {
                $ordersQuery->where('state', $queryState);
            }
        }

        $startDate = null;
        $endDate = null;

        if ($queryDateRange) {
            list($startDate, $endDate) = explode(' - ', $queryDateRange);
            $from = Carbon::parse($startDate)->startOfDay();
            $to = Carbon::parse($endDate)->endOfDay();

            $ordersQuery->whereBetween('created_at', [$from, $to]);
        }

        if ($exportExcel) {
            if ($ids) {
                $ordersQuery->whereIn('id', explode(',', $ids));
            }

            return (new ReturnPlanEntryWriter($ordersQuery->with('warehouse')->get(), '退仓入库清单.csv'))->download();
        }

        $orders = $ordersQuery->paginate(request('perPage', 20));

        return $this->response($orders);
    }

    public function search(Request $request)
    {
        // 扫描进来的原始Tracking
        $query1 = $request->input('query1');
        // 使用tracking规范自动调整的Tracking
        $query2 = $request->input('query2');

        $box = ReturnPlanEntryBox::with([
            'entry',
            'items.commodity'
        ])
            ->whereHas('entry')
            ->where(function ($query) use ($query1, $query2) {
                $query->where('trackingNumber', $query1)
                    ->orWhere('trackingNumber', $query2);
            })
            ->first();

        if (!$box) {
            return $this->response();
        }

        // box所属退仓入库单是否属于当前仓库
        $warehouseId = BulkCommodity::currentWarehouse();
        if ($warehouseId != $box->entry->warehouse_id) {
            return $this->response([], '退仓计划属于仓库: ' . $box->entry->warehouse_id . ', 当前仓库为：' . $warehouseId, 422);
        }
        // 这里不能抛出异常，需要前端根据状态来决定 是可以清点 还是上架
//        if (!$box->canCheck()) {
//            return $this->response([], 'Tracking状态不正确: ' . $box->state, 422);
//        }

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
        Helper::writeLog('return-plan-batch-putaway', '开始准备进行批量上架，清点id：' . $stockTakeId . '，上架数据' . json_encode($shelvesData));
        /**
         * 大宗的货物独有逻辑，大宗的货物不能上架流通区
         */
        StorageManager::tempBulkEntriesPutAwayNotRack($shelvesData);

        // 验证上架数据和清点数据是否一致
        // 首先拿取所有的清点数据
        $stockTakeIds = explode(',', $stockTakeId);

        // 拿取所有清点数据
        $stockTakeItems = WarehouseEntriesStocktakeItem::query()
//            ->with(['returnBox'])
            ->whereIn('stocktake_id', $stockTakeIds)
            ->get()
            ->keyBy('id');
        if ($stockTakeItems->pluck('warehouse_id')->unique()->count() > 1) {
            throw new LogicException('需要上架的清点单不属于同一个仓库，请检查后在此提交');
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
                throw new LogicException('清点数量和上架数量不一致，请检查');
            }
        });

        // 执行上架操作之前，锁定准备上架的这批储位
        $storageNumberList = collect($shelvesData)->pluck('storage_area', 'container_id')->toArray();
        $storageManager = new StorageManager();

        // 查看 是否有其他管理员正在执行上架操作
        $storageManager->batchStorageIsLock($storageNumberList, $warehouseId);

        // 固化下清点数据，接下来的每次上架都要来这个池子里面来找能够有数量上架的商品，
        $stockTakeItemsArray = $stockTakeItems->toArray();

        // 执行上架
        DB::transaction(function () use ($shelvesData, $storageNumberList, $storageManager, $stockTakeItemsArray, &$res, $now, $warehouseId, $stockTakeItems) {
            // 每个循环的count就是可上架的数量，执行上架之后，减少count
            $index = 0;
            foreach ($shelvesData as $data) {
                $index ++;
                Helper::writeLog('return-plan-batch-putaway', '第' . $index . '轮上架数据循环，上架data数据：' . json_encode($data));
                // 查看下要上架哪个产品
                $commodityId = $data['commodity_id'];
                // 要上架的数量
                $putCount = $data['count'];
                Helper::writeLog('return-plan-batch-putaway', '产品ID：' . $commodityId . '；需要上架的数量：' . $putCount . '；开始进行储位分配');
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
                        if ($putCount == 0) {
                            break;
                        }
                        if ($commodityId == $stockTakeItem['commodity_id'] && $stockTakeItem['count'] > 0) {
                            $index3++;
                            Helper::writeLog('return-plan-batch-putaway', "----|清点详情分配第{$index3}轮：，清点详情可分配数量：{$stockTakeItem['count']}，清点详情详细数据：" . json_encode($stockTakeItem));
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
                                Helper::writeLog('return-plan-batch-putaway', "----|清点详情分配第{$index3}轮：清点详情数据满足数量要求，剩余上架数量：{$putCount}：整理后的上架数据为：" . json_encode($putData));
                            } elseif ($stockTakeItem['count'] < $putCount) {
                                // 如果清点单里面的数量小于需要上架的数量，那么也给上了，剩下需要上架的数量从其他地方去找
                                $putData = $data;
                                $putData['count'] = $stockTakeItem['count'];
                                // 整理上架数据
                                $putShelvesData[] = $putData;

                                $putCount -= $stockTakeItem['count'];
                                // 这个清点数据的数量清零。
                                $stockTakeItemsArray[$key]['count'] = 0;
                                Helper::writeLog('return-plan-batch-putaway', "----|清点详情分配第{$index3}轮：清点详情数据【不满足】数量要求！剩余上架数量：{$putCount}：整理后的上架数据为：" . json_encode($putData));
                            }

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
                            $storageBatch = new BulkWarehousesPutStorageBatch();
                            $storageBatch->user_id = $userId;
                            $storageBatch->warehouse_id = $warehouseId;
                            $storageBatch->source = BulkWarehouseStorage::SOURCE_RETURN_PLAN_ENTRY;
                            $storageBatch->source_id = $entry->id;
                            $storageBatch->put_at = $now;
                            $storageBatch->save();

                            try {
                                // 进行尝试占用的判断，查看这批上架是否符合规范
                                WarehousesStorage::tryHoldJudge($putShelvesData, $warehouseId);
                                foreach ($putShelvesData as $shelves) {
                                    $count = $shelves['count'];
                                    $commodityId = $shelves['commodity_id'];
                                    $storageArea = $shelves['storage_area'];
                                    $maxcount = $shelves['maxcount'];
                                    $containerId = $shelves['container_id'];

                                    /** @var BulkCommodity|null $commodity */
                                    $commodity = BulkCommodity::query()
                                        ->find($commodityId);
                                    if (empty($commodity)) {
                                        throw new LogicException($commodityId . '，商品不存在');
                                    }
                                    // 库存变更
                                    /** @psalm-suppress UndefinedPropertyAssignment */
                                    $commodity->transferCount = $count;
                                    $manager = $commodity->getInventoryManager(InventoryLog::CHANGE_METHOD_RETURN_PLAN_ENTRY);
                                    $manager->setExternalData(
                                        array_merge(
                                            $shelves,
                                            [
                                                'container_type' => $shelves['container_type'] ?? Warehouse::CONTAINER_AREA_TYPE_DEFAULT,
                                                'warehouse_id' => $warehouseId,
                                                'stocktake_id' => $stockTakeId,
                                                'storageBatch' => $storageBatch,
                                                'stocktake_item_id' => $stockTakeItemId,
                                                'now' => $now,
                                            ]
                                        )
                                    );
                                    $manager->setMeta('头程号：' . $entry->entryId);
                                    $manager->setStorageArea($storageArea); // 设置区域
                                    $manager->setMaxcount($maxcount);  // 最大发货数量
                                    $manager->setContainerId($containerId);  // 储位编号
                                    $manager->doInventory();
                                    $res[] = $manager->result;
                                }

                                // 批量上架这里需要每个tracking都上架之后再进行扣费，
                                // 在每次上架都扣费的话，会产生重复扣费的情况
//                                $returnBox->performCheck();
//                                $returnBox->charge();

                                $storageManager->batchStorageDeleteLock($storageNumberList, $warehouseId, StorageManager::SOURCE_TYPE_RETURN_PLAN_ENTRIES);
                            } catch (\Throwable $e) {
                                // 解除储位锁定
                                $storageManager->batchStorageDeleteLock($storageNumberList, $warehouseId, StorageManager::SOURCE_TYPE_RETURN_PLAN_ENTRIES);
                                // 记录下系统级异常错误信息
                                if ($e instanceof \Exception) {
                                    Helper::writeLog('warehouse_3_0_error_info', json_encode(['大宗退仓入库批量上架异常', $e->getMessage(), $e->getTraceAsString()]));
                                }
                                throw $e;
                            }
                        }
                    }
                }
            }
            // 给上架的tracking进行扣费
            // 根据清点详情来进行扣费会产生重复扣费的问题
            // 记录下已经扣费的箱子，不要重复的扣费
            $chargeBoxList = [];
            $stockTakeItems->each(function ($item) use (&$chargeBoxList) {
                $returnBox = $item->returnBox;
                if (!in_array($returnBox->id, $chargeBoxList)) {
                    $returnBox->performCheck();
                    $returnBox->charge();

                    // 记录下已经扣费的箱子
                    $chargeBoxList[] = $returnBox->id;
                }
            });
        });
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
        /** @var WarehouseEntriesStocktake|null $stockTake */
        $stockTake = WarehouseEntriesStocktake::findOrFail($stockTakeId);
        /** @var ReturnPlanEntryBox|null $returnBox */
        $returnBox = $stockTake->items->first()->returnBox;

        // 拿取退仓计划
        /** @var ReturnPlanEntry|null $entry */
        $entry = $returnBox->entry;
        $warehouseId = $entry->warehouse_id;

        /**
         * 大宗货物独有逻辑，大宗货物不能上架流通区
         */
        StorageManager::tempBulkEntriesPutAwayNotRack($shelvesData);

        // 执行上架操作之前，锁定准备上架的这批储位
        $storageNumberList = collect($shelvesData)->pluck('storage_area', 'container_id')->toArray();
        $storageManager = new StorageManager();

        // 查看 是否有其他管理员正在执行上架操作
        $storageManager->batchStorageIsLock($storageNumberList, $warehouseId);

        DB::transaction(function () use ($shelvesData, $storageNumberList, $storageManager, $stockTakeId, &$res, $now, $warehouseId, $entry, $returnBox) {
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
            $storageBatch = new BulkWarehousesPutStorageBatch();
            $storageBatch->user_id = $userId;
            $storageBatch->warehouse_id = $warehouseId;
            $storageBatch->source = BulkWarehouseStorage::SOURCE_RETURN_PLAN_ENTRY;
            $storageBatch->source_id = $entry->id;
            $storageBatch->put_at = $now;
            $storageBatch->save();

            try {
                // 进行尝试占用的判断，查看这批上架是否符合规范
                WarehousesStorage::tryHoldJudge($shelvesData, $warehouseId);
                foreach ($shelvesData as $shelves) {
                    $count = $shelves['count'];
                    $commodityId = $shelves['commodity_id'];
                    $storageArea = $shelves['storage_area'];
                    $maxcount = $shelves['maxcount'];
                    $containerId = $shelves['container_id'];

                    /** @var BulkCommodity|null $commodity */
                    $commodity = BulkCommodity::query()
                        ->find($commodityId);
                    if (empty($commodity)) {
                        throw new LogicException($commodityId . '，商品不存在');
                    }
                    // 库存变更
                    /** @psalm-suppress UndefinedPropertyAssignment */
                    $commodity->transferCount = $count;
                    $manager = $commodity->getInventoryManager(InventoryLog::CHANGE_METHOD_RETURN_PLAN_ENTRY);
                    $manager->setExternalData(
                        array_merge(
                            $shelves,
                            [
                                'container_type' => $shelves['container_type'] ?? Warehouse::CONTAINER_AREA_TYPE_DEFAULT,
                                'warehouse_id' => $warehouseId,
                                'stocktake_id' => $stockTakeId,
                                'storageBatch' => $storageBatch,
                                'stocktake_item_id' => $shelves['stocktake_item_id'] ?? null,
                                'now' => $now,
                            ]
                        )
                    );
                    $manager->setMeta('订单号：' . $entry->entryId);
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

                $storageManager->batchStorageDeleteLock($storageNumberList, $warehouseId, StorageManager::SOURCE_TYPE_RETURN_PLAN_ENTRIES);
            } catch (\Throwable $e) {
                // 解除储位锁定
                $storageManager->batchStorageDeleteLock($storageNumberList, $warehouseId, StorageManager::SOURCE_TYPE_RETURN_PLAN_ENTRIES);
                // 记录下系统级异常错误信息
                if ($e instanceof \Exception) {
                    Helper::writeLog('warehouse_3_0_error_info', json_encode(['大宗退仓入库上架异常', $e->getMessage(), $e->getTraceAsString()]));
                }
                throw $e;
            }
        });

        return $this->response($res);
    }

    /**
     * @description 已启用，随后删除。
     * 退仓计划根据清点来上架
     */
    public function doPutAway(Request $request)
    {
        $id = $request->json('id'); // 清点的 id
        /** @var WarehouseEntriesStocktake $stockTake */
        $stockTake = WarehouseEntriesStocktake::findOrFail($id);

        if ($stockTake->status != WarehouseEntriesStocktake::STATUS_WAIT_PUT) {
            throw new LogicException('该清点记录不是等待上架状态');
        }

        $barcodes = $stockTake->items->map(function ($item) {
            /** @var BulkCommodity $bulkCommodity */
            $bulkCommodity = BulkCommodity::find($item->commodity_id);
            return [
                'barcode' => $bulkCommodity->barCode,
                'count' => $item->count,
            ];
        });

        $isTruck = $request->json('isTruck');
        $isInboundFirst = $request->json('isInboundFirst', false);

        $warehouseId = BulkCommodity::currentWarehouse();

        $returnBox = $stockTake->items->first()->returnBox;


        $entry = $returnBox->entry;

        $warehouseBox = BulkWarehouseBox::build(
            $barcodes,
            $warehouseId,
            BulkWarehouseStorage::SOURCE_RETURN_PLAN_ENTRY,
            $returnBox->trackingNumber,
            [],
            $isTruck,
        );

        DB::transaction(function () use ($stockTake, $entry, &$container, $returnBox, $warehouseBox, $isInboundFirst) {
            //创建上架批次记录
            $storageBatch = $this->createStorageBatch($warehouseBox, $entry);
            $warehouseBox->setMeta('storageBatch', $storageBatch);

            $manager = $warehouseBox->getInventoryManager(InventoryLog::CHANGE_METHOD_RETURN_PLAN_ENTRY);
            $manager->setMeta([
                'entry_no' => $entry->entryId,
                'entry_id' => $entry->id,
            ]);
            $manager->doInventory();
            $container = $manager->result;

            $returnBox->is_inbound_first = $isInboundFirst;

            $returnBox->save();
            $returnBox->performCheck($container->id);
            $returnBox->charge();

            $stockTake->runEvent("finished");
        });

        return $this->response($container);
    }

    /**
     * 退仓计划入库.
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function warehousePlan(Request $request)
    {

        return $this->doPutAway($request);

//        $tracking = $request->json('tracking');
//        $unExistBarcodes = $request->json('unExistBarcodes', []);
//        $barcodes = $request->json('barcodes', []);
//        $isTruck = $request->json('isTruck');
//        $isInboundFirst = $request->json('isInboundFirst');
//
//        $container = new stdClass();
//
//        $warehouseId = BulkCommodity::currentWarehouse();
//
//        $warehouseBox = BulkWarehouseBox::build(
//            $barcodes,
//            $warehouseId,
//            BulkWarehouseStorage::SOURCE_RETURN_PLAN_ENTRY,
//            $tracking,
//            $unExistBarcodes,
//            $isTruck
//        );
//
//        // 检查是否存在用户自建的退仓计划
//        $entryBox = ReturnPlanEntryBox::where('trackingNumber', $tracking)->first();
//
//        if ($entryBox) {
//            DB::transaction(function () use (&$container, $entryBox, $warehouseBox, $isInboundFirst) {
//                //创建上架批次记录
//                $storageBatch = $this->createStorageBatch($warehouseBox, $entryBox->entry);
//                $warehouseBox->setMeta('storageBatch', $storageBatch);
//
//                $manager = $warehouseBox->getInventoryManager(InventoryLog::CHANGE_METHOD_RETURN_PLAN_ENTRY);
//                $manager->setMeta([
//                    'entry_no' => $entryBox->entry->entryId,
//                    'entry_id' => $entryBox->entry->id,
//                ]);
//                $manager->doInventory();
//                $container = $manager->result;
//
//                $entryBox->is_inbound_first = $isInboundFirst;
//                $entryBox->save();
//                $entryBox->performCheck($container->id);
//                $entryBox->charge();
//            });
//        } else {
//            DB::transaction(function () use (&$container, $isTruck, $isInboundFirst, $tracking, $barcodes, $warehouseBox) {
//                //先创建上架批次记录，后面再给source Id 赋值。
//                $storageBatch = $this->createStorageBatch($warehouseBox, null);
//                $warehouseBox->setMeta('storageBatch', $storageBatch);
//
//                $entryAttributes = [
//                    'is_truck' => (bool)$isTruck,
//                    'is_inbound_first' => (bool)$isInboundFirst,
//                    'user_id' => $warehouseBox->userId(),
//                    'boxes_count' => 1,
//                ];
//                $entry = new ReturnPlanEntry($entryAttributes);
//                $entry->save();
//
//                $manager = $warehouseBox->getInventoryManager(InventoryLog::CHANGE_METHOD_RETURN_PLAN_ENTRY);
//                $manager->setMeta([
//                    'entry_no' => $entry->entryId,
//                    'entry_id' => $entry->id,
//                ]);
//                $manager->doInventory();
//                $container = $manager->result;
//
//                $boxAttributes = [
//                    'boxId' => 1,
//                    'trackingNumber' => $tracking,
//                    'container_id' => $container->id,
//                ];
//                $entry = ReturnPlanEntry::build($entry, $boxAttributes, $barcodes);
//
//                //给上架批次保存source id
//                $storageBatch->source_id = $entry->id;
//                $storageBatch->save();
//
//                $box = $entry->boxes()->first();
//                $box->is_inbound_first = $isInboundFirst;
//                $box->save();
//                $box->charge();
//            });
//        }
//
//        ReturnPlanEntryError::build($unExistBarcodes, $warehouseBox->userId(), $tracking, $warehouseId);
//
//        $box = ReturnPlanEntryBox::where('trackingNumber', $tracking)->first();
//        $newContainer = Redis::get('new_container_' . $box->entry->user_id);
//
//        $container->tracking = $tracking;
//
//        return $this->response($container);
    }

    protected function createStorageBatch(BulkWarehouseBox $warehouseBox, $entry = null)
    {
        //创建上架批次记录
        $storageBatch = new BulkWarehousesPutStorageBatch();
        $storageBatch->user_id = $warehouseBox->userId();
        $storageBatch->warehouse_id = $warehouseBox->warehouseId();
        //$storageBatch->type = $warehouseBox->storageType();
        $storageBatch->source = $warehouseBox->sourceFrom();
        $storageBatch->source_id = $entry ? $entry->id : null;
        $storageBatch->put_at = Carbon::now();
        $storageBatch->save();
        return $storageBatch;
    }

    public function showBox($boxId)
    {
        $box = ReturnPlanEntryBox::query()
            ->with('items.commodity')
            ->find($boxId);

        if (empty($box)) {
            throw new LogicException('box 详情未找到');
        }

        return $this->response($box);
    }

    public function destroy($id)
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

            return $this->response([], '删除成功');
        } else {
            return $this->response([], '已完成清点, 无法删除', 400);
        }
    }

    public function printLabel($id, $type)
    {
        $imageUrls = [];
        if ($type == 1) {
            $order = ReturnPlanEntry::find($id);
            $boxes = $order->boxes;
            foreach ($boxes as $box) {
                $imageUrls = array_merge($imageUrls, $order->getSortImage($box));
            }
        } else {
            $box = BulkStorageBox::where('tracking_no', $id)->first();
            $imageUrls = $box->entryBox->entry->getSortImage($box, true);
        }

        $file = $this->imagesToPdf($imageUrls);

        return redirect('/labels-dir/' . basename($file));
    }
}
