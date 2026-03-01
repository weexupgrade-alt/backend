<?php

namespace App\Services\Business\InboundOrder\PutAway\Logic;

use App\Commodity;
use App\Exceptions\LogicException;
use App\Helper;
use App\InboundOrderStocktake;
use App\InboundOrderStocktakeItem;
use App\InventoryLog;
use App\PutawayWarehouseStorageBatch;
use App\ReturnPlanEntry;
use App\Services\Business\InboundOrder\PutAway\Validator\ReturnPlanBatchPutAwayValidate;
use App\Services\Business\Inventory\StorageManager\StorageManager;
use App\Services\Business\ServiceAbstract;
use App\Warehouse;
use App\WarehouseStorage;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * 退仓计划批量上架
 * 根据提供的多个退仓计划的清点数据，以及需要上架的产品数据来进行上架
 */
class ReturnPlanBatchPutAwayService extends ServiceAbstract
{
    public array $rules = [
        ReturnPlanBatchPutAwayValidate::class
    ];

    public function run(): array
    {
        $data = $this->data;
        $shelvesData = $data['shelves_data'];
        $stockTakeId = $data['stocktake_id'];

        $res = [];
        /** @var string $now */
        $now = Carbon::now();

        Helper::writeLog('return-plan-batch-putaway', '------------------------------------');
        // @codingStandardsIgnoreLine
        Helper::writeLog(
            'return-plan-batch-putaway',
            // @codingStandardsIgnoreLine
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
            // @codingStandardsIgnoreLine
            Helper::writeLog(
                'return-plan-batch-putaway',
                // @codingStandardsIgnoreLine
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
            // @codingStandardsIgnoreLine
            Helper::writeLog('return-plan-batch-putaway', '第' . $index . '轮上架数据循环，上架data数据：' . json_encode($data));
            // 查看下要上架哪个产品
            $commodityId = $data['commodity_id'];
            // 要上架的数量
            $putCount = $data['count'];
            // @codingStandardsIgnoreLine
            Helper::writeLog(
                'return-plan-batch-putaway',
                // @codingStandardsIgnoreLine
                '产品ID：' . $commodityId . '；需要上架的数量：' . $putCount . '；开始进行储位分配'
            );
            // 去清点池子里面找到对应的产品，这里分两种情况，清点池子里面的产品数量够上，那么就整理数据进行上架
            // 如果某一个清点单里面的商品只够上架一部分，那么这一部分就也先上。
            $index2 = 0;
            while (true) {
                $index2++;
                // @codingStandardsIgnoreLine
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
                        // @codingStandardsIgnoreLine
                        Helper::writeLog(
                            'return-plan-batch-putaway',
                            // @codingStandardsIgnoreLine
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
                            // @codingStandardsIgnoreLine
                            Helper::writeLog(
                                'return-plan-batch-putaway',
                                // @codingStandardsIgnoreLine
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
                            // @codingStandardsIgnoreLine
                            Helper::writeLog(
                                'return-plan-batch-putaway',
                                // @codingStandardsIgnoreLine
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
                                        throw new LogicException(
                                            Helper::trans('return-plan-entries.commodity-not-exist', ['id' => $commodityId])
                                        );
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
                                    // @codingStandardsIgnoreLine
                                    Helper::writeLog(
                                        'warehouse_3_0_error_info',
                                        // @codingStandardsIgnoreLine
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

        return $res;
    }
}
