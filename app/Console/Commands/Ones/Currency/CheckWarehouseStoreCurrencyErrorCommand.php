<?php

namespace App\Console\Commands\Ones\Currency;

use App\BulkStorageHistory;
use App\BulkWarehousesPutCommodityBatch;
use App\BulkWarehousesPutStorageBatch;
use App\BulkWarehouseStorage;
use App\Warehouse;
use App\WarehousesStorageCommodity;

class CheckWarehouseStoreCurrencyErrorCommand extends \Illuminate\Console\Command
{
    protected $signature = 'ones:check-warehouse-store-currency-error';

    protected $description = '一次性脚本，多币种检测一下储位仓库和币种不一致的错误';

    public function handle(): void
    {
        // 首先查看 对应的数据错误的数据有多少。
        // 小包
        $commodityCount = 0;
        WarehousesStorageCommodity::query()->chunkById(1000, function ($rows) use (&$commodityCount) {
            foreach ($rows as $row) {
                $warehouseId = $row->warehouse_id;
                $currency = Warehouse::getCurrencyForWarehouseId($warehouseId);

                if ($row->currency != $currency) {
                    // 币种不符合
                    $commodityCount++;
                    WarehousesStorageCommodity::query()->where('id', $row->id)->withTrashed()->update(['currency' => $currency]);
                    $this->info('小包：id：' . $row->id . ' | 储位币种和仓库币种不符合。修复完毕');
                }
            }
        });

        // 大宗商品批次
        $bulkCommodityBatchCount = 0;
        BulkWarehousesPutCommodityBatch::query()->chunkById(1000, function ($rows) use (&$bulkCommodityBatchCount) {
            foreach ($rows as $row) {
                // 查询父级储位，拿取到仓库id
                /** @var BulkWarehousesPutStorageBatch $bwpb */
                $bwpb = BulkWarehousesPutStorageBatch::query()->find($row->parent_batch_id);
                $warehouseId = $bwpb->warehouse_id;
                $currency = Warehouse::getCurrencyForWarehouseId($warehouseId);

                if ($row->currency != $currency) {
                    // 币种不符合
                    $bulkCommodityBatchCount++;
                    BulkWarehousesPutCommodityBatch::query()->where('id', $row->id)->withTrashed()->update(['currency' => $currency]);
                    $this->info('大宗商品批次：id：' . $row->id . ' | 储位币种和仓库币种不符合。修复完毕');
                }
            }
        });

        //大宗储位
        $bulkCommodityHistory = 0;
        BulkStorageHistory::query()->chunkById(1000, function ($rows) use (&$bulkCommodityHistory) {
            foreach ($rows as $row) {
                /** @var BulkWarehouseStorage $storage */
                $storage = BulkWarehouseStorage::query()->findOrFail($row->container_id);
                $warehouseId = $storage->warehouse_id;
                $currency = Warehouse::getCurrencyForWarehouseId($warehouseId);

                if ($row->currency != $currency) {
                    // 币种不符合
                    $bulkCommodityHistory++;
                    BulkStorageHistory::query()->where('id', $row->id)->update(['currency' => $currency]);
                    $this->info('大宗商品储位：id：' . $row->id . ' | 储位币种和仓库币种不符合。修复完毕');
                }
            }
        });

        $this->info('小包储位币种不符合已修复的数量有：' . $commodityCount);
        $this->info('大宗商品批次币种不符合已修复的数量有：' . $bulkCommodityBatchCount);
        $this->info('大宗储位币种不符合已修复的数量有：' . $bulkCommodityHistory);
    }
}
