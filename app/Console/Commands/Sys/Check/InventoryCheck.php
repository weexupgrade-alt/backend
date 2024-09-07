<?php

namespace App\Console\Commands\Sys\Check;

use App\BulkWarehouseInventoryLog;
use App\Helper;
use App\InventoryLog;
use App\Services\Notify\Feishu;
use App\WarehouseInventoryLog;
use Illuminate\Console\Command;

/**
 * https://github.com/zipto/backend-app/issues/1381#issuecomment-1631708809
 * 库存对账检查1，逻辑如下：
 * 1. 遍历昨天产生的出入库日志，对每一条日志：
 * 1.1. 校验其 beforeQuantity + AddQuantity / - deduceQuantity = afterQuantity.
 * 1.2. 找到该商品的前一条出入库日志，校验其 afterQuantity = 当前日志的 beforeQuantity
 */
class InventoryCheck extends Command
{
    protected $signature = 'inventory:check-1';

    protected $description = '库存对账检查1';

    /**
     * 1.1 检查该条日志 beforeQuantity + AddQuantity / - deduceQuantity = afterQuantity.
     * @param WarehouseInventoryLog|BulkWarehouseInventoryLog $log
     * @return bool
     */
    private function checkCurrent(WarehouseInventoryLog|BulkWarehouseInventoryLog $log)
    {
        $result = $log->before_quantity + $log->add_quantity - $log->deduce_quantity == $log->after_quantity;
        if (!$result) {
            Helper::writeLog('inventory-check-1', 'current not equal' . json_encode($log->toArray()));
        }
        return $result;
    }

    /**
     * 1.2 找到该商品的前一条出入库日志，校验其 afterQuantity = 当前日志的 beforeQuantity
     * @param WarehouseInventoryLog|BulkWarehouseInventoryLog $log
     * @return bool
     */
    private function checkPrevious(WarehouseInventoryLog|BulkWarehouseInventoryLog $log)
    {
        $previous = $log->getPreviousRecord();
        if (!$previous) {
            return true;
        }
        /**
         * @psalm-suppress UndefinedMagicPropertyFetch
         */
        if ($previous->total_quantity != $log->before_quantity && $previous->after_quantity != $log->before_quantity) {
            Helper::writeLog('inventory-check-1', 'previous not equal' . json_encode($log->toArray()) . json_encode($previous->toArray()));
            return false;
        }
        return true;
    }


    public function checkByType($type)
    {
        $totalCount = 0;
        $errorCount = 0;
        if ($type == 'commodity') {
            $query = WarehouseInventoryLog::query();
        } else {
            $query = BulkWarehouseInventoryLog::query();
        }
        $query->where('created_at', '>', now()->subDay()->startOfDay())
            ->whereIn('event', [
                InventoryLog::EVENT_BULK_COMMODITY_STORAGE_CHANGE,
                InventoryLog::EVENT_COMMODITY_STORAGE_CHANGE,
                InventoryLog::EVENT_BULK_SCATTERED_CHANGE,
            ])
            ->chunkById(100, function ($logs) use (&$totalCount, &$errorCount) {
                foreach ($logs as $log) {
                    $totalCount += 1;
                    if (!$this->checkCurrent($log) || !$this->checkPrevious($log)) {
                        $errorCount += 1;
                    }
                }
            });
        return [$totalCount,$errorCount];
    }

    public function handle(): void
    {
        //根据配置切换到主从DB，读自动到从库，写自动到主库
        Helper::switchReadDatabase(true);

        list($commodityTotalCount, $commodityErrorCount) = $this->checkByType('commodity');
        list($bulkTotalCount, $bulkErrorCount) = $this->checkByType('bulk');
        $yesterday = now()->subDay()->toDateString();
        $message = "$yesterday 出入库日志连续性检验：\n";
        $message .= "大宗出入库日志，共：$bulkTotalCount 条, 其中不连续：$bulkErrorCount 条\n";
        $message .= "小包出入库日志，共：$commodityTotalCount 条, 其中不连续：$commodityErrorCount 条\n";
        $level = $bulkErrorCount == 0 && $commodityErrorCount == 0 ? Feishu::LEVEL_INFO : Feishu::LEVEL_ERROR;
        Feishu::sendNotifyText($message, $level, [
            Feishu::TAG_STORAGE,
        ]);
    }
}
