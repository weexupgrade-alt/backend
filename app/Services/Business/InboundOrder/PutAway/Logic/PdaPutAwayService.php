<?php

namespace App\Services\Business\InboundOrder\PutAway\Logic;

use App\Commodity;
use App\Exceptions\LogicException;
use App\Helper;
use App\InboundOrder;
use App\InboundOrderStocktake;
use App\Services\Business\InboundOrder\PutAway\Validator\PdaPutAwayValidate;
use App\Services\Business\Inventory\StorageManager\StorageManager;
use App\Services\Business\ServiceAbstract;
use App\WarehouseStorage;
use Illuminate\Support\Facades\DB;

class PdaPutAwayService extends ServiceAbstract
{
    public array $rules = [
        PdaPutAwayValidate::class,
    ];

    public function run(): mixed
    {
        $data = $this->data;

        $id = $data['id'];
        $nowQueryTime = $data['nowQueryTime'];
        // 上架数据
        $shelvesData = $data['shelves_data'] ?? null;

        /** @var InboundOrder $entry */
        $entry = InboundOrder::query()->where('id', $id)->first();

        // 拿取头程单的清点数据
        $stocktakes = InboundOrderStocktake::query()
            ->whereIn('source', [
                InboundOrderStocktake::SOURCE_TYPE_BULK_ENTRIES_NON_TRANSPORT,
                InboundOrderStocktake::SOURCE_TYPE_WAREHOUSE_ENTRIES
            ])
            ->where('source_id', $entry->id)
            ->where('status', '<>', InboundOrderStocktake::STATUS_FINISHED)
            ->where('created_at', '<=', date('Y-m-d H:i:s', $nowQueryTime))
            ->get();

        if (count($stocktakes) == 0) {
            throw new LogicException(
                Helper::trans(
                    'warehouse.no_stocktake_data_found',
                    [
                        'entryId' => $entry->entryId
                    ]
                )
            );
        }

        // 返回数据
        $res = null;

        // 上架的产品批量拿取一下
        $commodityList = Commodity::query()
            ->whereIn('id', array_column($shelvesData, 'commodity_id'))
            ->get()
            ->keyBy('id');
        // 实例化工具类
        $storageManager = new StorageManager();

        try {
            // 做一个事务
            DB::transaction(function () use (
                &$res,
                $entry,
                $shelvesData,
                $commodityList,
                $stocktakes,
                $storageManager
            ) {
                // 在上架之前，要拆分这些上架数据，因为可能需要上架同一储位的10个产品是不同清点里面的，
                // 找到每个上架产品对应的清点，以及整理好对应的上架数量。
                foreach ($shelvesData as $shelve) {
                    // 准备上架数量
                    $count = $shelve['count'];
                    while ($count > 0) {
                        /** @var Commodity $commodity */
                        $commodity = $commodityList[$shelve['commodity_id']];
                        $stocktakeItems = collect();
                        // 筛选一下清点详情，找到对应的产品，以及产品的上架数量
                        $stocktakes->each(function ($stocktake) use ($commodity, &$stocktakeItems) {
                            $stocktake->items()->get()->filter(function ($item) use ($commodity) {
                                // 过滤一下， 找到对应产品，并且已经上架数量小于清点数量
                                return $item->commodity_id == $commodity->id && $item->put_item_count < $item->count;
                            })->each(function ($item) use (&$stocktakeItems) {
                                $stocktakeItems->push($item);
                            });
                        });
                        // 拿取所有清点详情的可上架数量，比对下是否能够上架
                        $stocktakeItemSumCommodityCount = $stocktakeItems->sum(function ($item) {
                            /** @phpstan-ignore-next-line */
                            return $item->count - $item->put_item_count;
                        });

                        // 记录一些日志
                        // @codingStandardsIgnoreStart
                        Helper::writeLog('temp', 'pda上架 头程编号：' . $entry->entryId . ' | ' . $entry->id);
                        Helper::writeLog('temp', 'pda上架 清点数据：' . json_encode($stocktakes->toArray()));
                        $log = 'pda上架' . ' $stocktakeItemSumCommodityCount:' . $stocktakeItemSumCommodityCount;
                        $log .= '；清点详情' . json_encode($stocktakeItems->toArray());
                        // @codingStandardsIgnoreEnd
                        Helper::writeLog('temp', $log);

                        // 不太对，如果当前的清点详情不足以支撑上架的话，应该再去看下有没有新的清点详情可用了，如果所有清点详情都不足，那就要报错了。
                        if ($stocktakeItemSumCommodityCount < $count) {
                            throw new LogicException(
                                Helper::trans('warehouse.no_count_stocktake_count', [
                                    'barCode' => $commodity->barCode,
                                ])
                            );
                        }
                        $stocktakeItem = $stocktakeItems->first();
                        if (empty($stocktakeItem)) {
                            throw new LogicException(
                                Helper::trans('warehouse.no_enough_stocktake_count', [
                                    'barCode' => $commodity->barCode,
                                ])
                            );
                        }
                        // 当前清点单可以上架的数量。
                        $canCount = $stocktakeItem->count - $stocktakeItem->put_item_count;
                        $canCount = min($canCount, $count);
                        // 整理上架数据，开始去上架
                        $tempData = $shelve;
                        $tempData['count'] = $canCount;
                        $tempData['stocktake_item_id'] = $stocktakeItem->id;
                        $tempShelvesData = [
                            $tempData
                        ];

                        // 执行上架操作之前，锁定准备上架的这批储位
                        $storageNumberList = $storageManager->getPutAwayContainerAndArea($tempShelvesData);
                        // 查看 是否有其他管理员正在执行上架操作
                        $storageManager->batchStorageIsLock($storageNumberList, $entry->warehouse_id);

                        try {
                            // 进行尝试占用的判断，查看这批上架是否符合规范
                            WarehouseStorage::tryHoldJudge($tempShelvesData, $entry->warehouse_id, false);
                            // 储位排他锁
                            $storageManager->exclusiveBatchStorageLock(
                                StorageManager::SOURCE_TYPE_PUTAWAY,
                                $entry->id,
                                InboundOrder::class,
                                \auth()->id(),
                                $entry->warehouse_id,
                                $tempShelvesData,
                                false,
                            );
                            $res = $entry->runCharge([$tempShelvesData, $stocktakeItem->stocktake_id, false]);

                            // 解除储位锁定
                            $storageManager->batchStorageDeleteLock(
                                $storageNumberList,
                                $entry->warehouse_id,
                                StorageManager::SOURCE_TYPE_PUTAWAY
                            );
                        } catch (\Throwable $e) {
                            // 这里主要释放锁
                            // 解除储位锁定
                            $storageManager->batchStorageDeleteLock(
                                $storageNumberList,
                                $entry->warehouse_id,
                                StorageManager::SOURCE_TYPE_PUTAWAY
                            );
                            // 抛出异常到外层，记录异常。
                            throw $e;
                        }
                        $count -= $canCount;
                    }
                }
            });
        } catch (\Throwable $e) {
            // 记录下系统级异常错误信息
            if ($e instanceof \Exception) {
                Helper::writeLog(
                    'warehouse_3_0_error_info',
                    // @codingStandardsIgnoreLine
                    json_encode(['PDA小包头程上架异常', $e->getMessage(), $e->getTraceAsString()])
                );
            }
            throw $e;
        }
        return $res;
    }
}
