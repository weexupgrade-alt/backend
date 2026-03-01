<?php

namespace App\Services\Business\InboundOrder\ShelvesStorage\Logic\CommonLogic;

use App\Commodity;
use App\Exceptions\LogicException;
use App\Helper;
use App\InboundOrder;
use App\InboundOrderStocktake;
use App\InboundOrderStocktakeItem;
use App\Models\InboundOrderStocktakeBox;
use App\Services\Business\Inventory\StorageManager\ShelvesManager;
use App\Services\Business\Inventory\StorageManager\TransportShelvesManager;
use Illuminate\Support\Facades\DB;

class CommonShelvesStorageLogic
{
    /**
     * @throws LogicException
     */
    public static function shelvesStorage($data): array
    {
        $returnData = [
            'data' => [],
            'total' => 0,
        ];

        $warehouseId = $data['warehouse_id'] ?? null;
        // 是否批量根据清点数据来进行储位推荐
        $isBatch = $data['is_batch_stocktake'] ?? false;
        $stockTakeId = $data['stocktake_id'] ?? null;
        $sourceId = $data['source_id'] ?? null;
        $sourceType = $data['source_type'] ?? null;

        $barCode = $data['barCode'] ?? null;
        $count = $data['count'] ?? null;

        // 是否超大储位推荐
        $isLarge = $data['isLarge'] ?? false;
        $isLarge = filter_var($isLarge, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);

        // 针对传递的数据判断是否可以推荐储位
        if (empty($stockTakeId)) {
            if (empty($count) || empty($warehouseId) || empty($barCode)) {
                throw new LogicException(Helper::trans('warehouse-entries.shelves-storage-info.key-params-missing'));
            }
        }
        DB::transaction(function () use (
            &$returnData,
            $barCode,
            $warehouseId,
            $count,
            $sourceType,
            $sourceId,
            $stockTakeId,
            $isBatch,
            $isLarge
        ) {
            if (!empty($stockTakeId)) {
                // 这里要分出来一个分支，如果是批量根据清点数据来进行储位推荐，那么这里要查出来多个清点单
                if ($isBatch) {
                    $stockTakeIds = explode(',', $stockTakeId);
                    $stockTakes = InboundOrderStocktake::query()->whereIn('id', $stockTakeIds)->get();

                    // 查询所有清点详情
                    $stockTakeItems = InboundOrderStocktakeItem::query()
                        ->whereIn('stocktake_id', $stockTakes->pluck('id')->toArray())
                        ->get();

                    // 首先看下这批过来的清点单 是否有不同仓库的
                    if ($stockTakeItems->pluck('warehouse_id')->unique()->count() > 1) {
                        throw new LogicException(
                            Helper::trans('warehouse-entries.shelves-storage-info.multi-warehouse-not-allowed')
                        );
                    }

                    // 继续整理出来所有产品数据，将其产品数据汇总
                    $source = $stockTakes->first()->source;
                    $warehouseId = $stockTakeItems->first()->warehouse_id;
                    // 开始循环整理所有数据
                    $shelvesPreData = $stockTakeItems->groupBy('commodity_id')->map(function ($items) {
                        $first = $items->first();
                        // 获取储位推荐，要推荐的数量应该是清点数量 - 清点中已上架的数量
                        $first->count = $items->sum('count') - $items->sum('put_item_count');
                        return $first;
                    })
                        ->values();

                    foreach ($shelvesPreData as $stockTakeItem) {
                        $manager = new ShelvesManager(
                            "",
                            $stockTakeItem->commodity_id,
                            $warehouseId,
                            $stockTakeItem->count,
                            $source,
                            $stockTakeItem->commodity_id
                        );
                        $shelvesStorageInfo = $manager->shelvesStorageInfo();
                        foreach ($shelvesStorageInfo as $key => $info) {
                            $shelvesStorageInfo[$key]['stock_count'] = $stockTakeItem->count;
                            $shelvesStorageInfo[$key]['stocktake_item_id'] = $stockTakeItem->id;
                        }
                        $returnData['data'] = array_merge_recursive($returnData['data'], $shelvesStorageInfo);
                        $returnData['total'] += 1;
                    }
                } else {
                    // 走从清点单来查询推荐信息
                    /** @var InboundOrderStocktake $stockTake */
                    $stockTake = InboundOrderStocktake::query()->find($stockTakeId);
                    if ($stockTake == null) {
                        throw new LogicException(
                            Helper::trans('warehouse-entries.shelves-storage-info.stocktake-not-found')
                        );
                    }

                    // 修改清点单状态
                    if ($stockTake->canRunEvent('wait_put')) {
                        $stockTake->runEvent('wait_put');
                    }

                    if (!$stockTake->is_transport) {
                        //非转运推荐
                        //count=0的清点不需要推荐储位
                        $stockTakeItems = InboundOrderStocktakeItem::query()
                            ->where('stocktake_id', $stockTakeId)
                            ->where("count", ">", 0)
                            ->get();

                        if ($stockTakeItems->isEmpty()) {
                            throw new LogicException(
                                Helper::trans('warehouse-entries.shelves-storage-info.empty-stocktake-items')
                            );
                        }

                        foreach ($stockTakeItems as $stockTakeItem) {
                            /** @psalm-suppress all */
                            $stockTakeCount = $stockTakeItem->count - $stockTakeItem->put_item_count;
                            /** @psalm-suppress all */
                            $manager = new ShelvesManager(
                                "",
                                $stockTakeItem->commodity_id,
                                $stockTakeItem->warehouse_id,
                                $stockTakeCount,
                                $stockTake->source,
                                $stockTake->source_id,
                                $stockTake->is_transport,
                                $isLarge
                            );
                            $shelvesStorageInfo = $manager->shelvesStorageInfo();
                            foreach ($shelvesStorageInfo as $key => $info) {
                                $shelvesStorageInfo[$key]['stock_count'] = $stockTakeItem->count;
                                /** @psalm-suppress all */
                                $shelvesStorageInfo[$key]['stocktake_item_id'] = $stockTakeItem->id;
                            }
                            $returnData['data'] = array_merge_recursive($returnData['data'], $shelvesStorageInfo);
                            $returnData['total'] += 1;
                        }
                    } else {
                        //转运推荐：未放满的已占据储位（最多20个储位）+ 1个新的未占据储位（只能是密集区和卡板区）
                        $entry = InboundOrder::query()->where('id', $stockTake->source_id)->first();
                        if (!$entry) {
                            throw new LogicException(
                                Helper::trans('warehouse-entries.shelves-storage-info.inbound-order-not-found')
                            );
                        }
                        //转运箱子详情表
                        $stockTakeBoxes = InboundOrderStocktakeBox::query()->with(['box' => function ($query) {
                            $query->select('id', 'boxId', 'state');
                        }])->where('stocktake_id', $stockTakeId)->select(['box_id', 'id', 'stocktake_id'])->get();
                        if ($stockTakeBoxes->isEmpty()) {
                            throw new LogicException(
                                Helper::trans('warehouse-entries.shelves-storage-info.empty-stocktake-boxes')
                            );
                        }

                        $manager = new TransportShelvesManager(
                            0,
                            $entry->warehouse_id,
                            $stockTakeBoxes->count(),
                            $stockTake->source,
                            $stockTake->source_id,
                            $entry->user_id,
                            $stockTake->is_transport,
                            $isLarge // 是否超大储位推荐
                        );
                        $shelvesStorageInfo = $manager->shelvesStorageInfo();
                        $returnData['data'] += $shelvesStorageInfo;
                        $returnData['stock_take_boxes'] = $stockTakeBoxes;
                        $returnData['total'] += 1;
                    }
                }
            } else {
                // 走单个商品推荐
                /** @var Commodity $commodity */
                $commodity = Commodity::query()->where('barCode', $barCode)->first();
                $manager = new ShelvesManager("", $commodity->id, $warehouseId, $count, $sourceType, $sourceId);
                $shelvesStorageInfo = $manager->shelvesStorageInfo();
                $returnData['data'] += $shelvesStorageInfo;
                $returnData['total'] += 1;
            }
        });
        $returnData['total'] = count($returnData['data']);
        // 在返回之前，查看本次推荐的储位当中是否有缓存的储位，现阶段是一个总览的显示，不用每个储位的缓存时间都拉出来，
        $cacheStorageTime = collect($returnData['data'])->max('cacheStorageTime');
        $returnData['cacheStorageTime'] = $cacheStorageTime;
        return $returnData;
    }
}
