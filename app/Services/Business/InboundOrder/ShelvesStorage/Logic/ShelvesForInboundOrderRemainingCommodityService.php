<?php

namespace App\Services\Business\InboundOrder\ShelvesStorage\Logic;

use App\Commodity;
use App\Exceptions\LogicException;
use App\Helper;
use App\InboundOrder;
use App\InboundOrderStocktake;
use App\Services\Business\InboundOrder\ShelvesStorage\Validator\ShelvesForInboundOrderRemainingCommodityValidate;
use App\Services\Business\Inventory\StorageManager\ShelvesManager;
use App\Services\Business\ServiceAbstract;

/**
 * 针对指定头程， 指定产品剩余未上架数量的储位推荐
 * 例如： 头程A，订单内产品a 数量100，已经上架了 30个，剩余70个未上架
 * 那么 此功能会获取产品a 剩余的 70个产品的储位推荐
 *
 * 现在 pad 正在使用此功能
 *
 *  返回值具体可以查看 api fox文档。 https://app.apifox.com/link/project/3636588/apis/api-127136145
 */
class ShelvesForInboundOrderRemainingCommodityService extends ServiceAbstract
{
    public array $rules = [
        ShelvesForInboundOrderRemainingCommodityValidate::class
    ];

    /**
     * @throws LogicException
     */
    public function run(): array
    {
        $data = $this->data;
        $warehouseId = $data['warehouseId'];
        $entryId = $data['entryId'];
        $barCode = $data['barCode'];
        /** @var Commodity $commodity */
        $commodity = Commodity::query()->where('barCode', $barCode)->first();

        // 拿取头程单信息
        $inboundOrder = InboundOrder::query()
            ->where('entryId', $entryId)
            ->where('warehouse_id', $warehouseId)
            ->first();

        if (empty($inboundOrder)) {
            throw new LogicException(
                Helper::trans('warehouse-storage.get-stock-barcode-recommend.entry-not-found', [
                    'entryId' => $entryId
                ])
            );
        }

        // 拿取此头程内所有的清点单和清点详请
        $stocktake = InboundOrderStocktake::query()
            ->whereIn('source', [
                InboundOrderStocktake::SOURCE_TYPE_BULK_ENTRIES_NON_TRANSPORT,
                InboundOrderStocktake::SOURCE_TYPE_WAREHOUSE_ENTRIES
            ])
            ->where('source_id', $inboundOrder->id)
            ->where('status', '<>', InboundOrderStocktake::STATUS_FINISHED)
            ->get();

        // 此数值为此头程清点单内，此商品已清点还未上架的数量。
        $commodityCount = 0;
        // 接下来去循环所有的清点详情，找到对应的产品数据
        $stocktake->each(function ($item) use ($commodity, &$commodityCount) {
            $item->items->each(function ($item) use ($commodity, &$commodityCount) {
                if ($item->commodity_id == $commodity->id) {
                    $commodityCount += $item->count - $item->put_item_count;
                }
            });
        });

        // 针对需要上架的产品数量进行储位推荐
        $returnData = [
            'data' => [],
        ];
        // 走单个商品推荐
        $manager = new ShelvesManager(
            "",
            $commodity->id,
            $warehouseId,
            $commodityCount,
            ShelvesManager::SOURCE_TYPE_WAREHOUSE_ENTRIES,
            $inboundOrder->id
        );

        $shelvesStorageInfo = $manager->shelvesStorageInfo();
        $returnData['data'] += $shelvesStorageInfo;
        $returnData['total'] = count($returnData['data']);
        // 在返回之前，查看本次推荐的储位当中是否有缓存的储位，现阶段是一个总览的显示，不用每个储位的缓存时间都拉出来，
        $cacheStorageTime = collect($returnData['data'])->max('cacheStorageTime');
        $returnData['cacheStorageTime'] = $cacheStorageTime;
        $returnData['commodityCount'] = $commodityCount;
        $returnData['nowQueryTime'] = time();

        return $returnData;
    }
}
