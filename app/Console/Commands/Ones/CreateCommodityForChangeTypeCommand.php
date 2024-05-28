<?php

namespace App\Console\Commands\Ones;

use App\BulkCommodity;
use App\Commodity;
use App\Exceptions\LogicException;
use App\Models\WarehouseStorageTask;
use Illuminate\Console\Command;

/**
 * 给大转小、小转大 未完成任务创建商品
 * 因为大转小转改为了提交时就创建商品（ https://github.com/zipto/backend-app/issues/2601 )
 * 那么有一些未完成的任务，就需要为其创建商品，这样才能避免在完成任务时找不到商品而报错
 */
class CreateCommodityForChangeTypeCommand extends Command
{
    protected $signature = 'create:commodity-for-change-type';

    protected $description = '给大转小、小转大 未完成任务创建商品';

    private function infoAndLog($message)
    {
        $this->line($message);
        \App\Helper::writeLog('create-commodity-for-change-type', $message);
    }

    public function handle(): void
    {
        $this->infoAndLog('开始为小转大任务创建商品');
        WarehouseStorageTask::where('source_type', WarehouseStorageTask::SOURCE_COMMODITIES_CHANGE_TYPE)
            ->whereNotIn('status', [WarehouseStorageTask::STATUS_FINISHED, WarehouseStorageTask::STATUS_CANCELED])
            ->chunkById(1000, function ($tasks) {
                foreach ($tasks as $task) {
                    $this->infoAndLog("开始检查小转大任务 {$task->id} 是否需要创建商品");
                    $commodity = $task->commodity;
                    $bulkCommodity = BulkCommodity::where('barCode', $task->log->meta['new_barCode'])->first();
                    if ($bulkCommodity && $bulkCommodity->user_id != $commodity->user_id) {
                        throw new LogicException("Barcode is exists, please choose new one.");
                    }
                    // 如果大宗商品不存在，在此新建
                    if (!$bulkCommodity) {
                        $this->infoAndLog("开始创建条码为 {$task->log->meta['new_barCode']} 的大宗商品");
                        $data = $commodity->toArray();
                        $attributes = Commodity::changeAbleColumns();
                        $data = array_filter($data, function ($v, $key) use ($attributes) {
                            return in_array($key, $attributes);
                        }, ARRAY_FILTER_USE_BOTH);
                        $bulkCommodity = new BulkCommodity($data);
                        $bulkCommodity->barCode = $task->log->meta['new_barCode'];
                        $bulkCommodity->save();
                    } else {
                        $this->infoAndLog("条码为 {$task->log->meta['new_barCode']} 的大宗商品已存在，无需创建");
                    }
                }
            });

        $this->infoAndLog('开始为大转小任务创建商品');
        WarehouseStorageTask::whereIn('source_type', [
            WarehouseStorageTask::SOURCE_BULK_COMMODITY_CHANGE_TYPE,
            WarehouseStorageTask::SOURCE_RETURN_PLAN_COMMODITY_CHANGE_TYPE
        ])
            ->whereNotIn('status', [WarehouseStorageTask::STATUS_FINISHED, WarehouseStorageTask::STATUS_CANCELED])
            ->chunkById(1000, function ($tasks) {
                foreach ($tasks as $task) {
                    $this->infoAndLog("开始检查大转小任务 {$task->id} 是否需要创建商品");
                    $bulkCommodity = $task->bulkCommodity;
                    $commonCommodity = Commodity::where('SKU', $bulkCommodity->SKU)->first();

                    if ($commonCommodity && $commonCommodity->user_id != $bulkCommodity->user_id) {
                        throw new LogicException("SKU is exists, please choose new one.");
                    }

                    // 如果小包商品不存在，在此新建
                    if (!$commonCommodity) {
                        $this->infoAndLog("开始创建SKU为 {$bulkCommodity->SKU} 的小包商品");
                        $data = $bulkCommodity->toArray();
                        $attributes = BulkCommodity::changeAbleColumns();

                        // 筛选能够作为转化参数的数据
                        $data = array_filter($data, function ($v, $key) use ($attributes) {
                            return in_array($key, $attributes);
                        }, ARRAY_FILTER_USE_BOTH);

                        $commonCommodity = new Commodity($data);
                        $commonCommodity->save();
                    } else {
                        $this->infoAndLog("SKU为 {$bulkCommodity->SKU} 的小包商品已存在，无需创建");
                    }
                }
            });
    }
}
