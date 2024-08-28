<?php

namespace App\Console\Commands\Sys\Check;

use App\BulkCommodity;
use App\BulkWarehouseInventoryLog;
use App\Commodity;
use App\Helper;
use App\InventoryLog;
use App\Services\Notify\Feishu;
use App\WarehouseInventoryLog;
use Illuminate\Console\Command;
use App\OldBulkWarehouseInventoryLog;
use App\OldWarehouseInventoryLog;
use Illuminate\Support\Facades\DB;

/**
 * https://github.com/zipto/backend-app/issues/1381#issuecomment-1631708809
 * 库存对账检查2，逻辑如下：
 * 2. 对于今天变动库存的商品，做校验：
 * 2.1. 今天之前最晚一条出入库记录，从而获得今天之前的库存数量。 校验： 今天之前的数量 + 今天变动的数量 = 当前的库存数量
 * 2.2. 找到该商品今天最晚的变动记录，即可得到最后一次变动后的库存数量， 校验等于当前库存数量。
 */
class InventoryCheck2 extends Command
{
    protected $signature = 'inventory:check-2';

    protected $description = '库存对账检查2';

    private function getQueryByType($type, $commodityId, $warehouseId, $oldTable = false)
    {
        if ($oldTable) {
            $model = DB::table('v2_warehouse_inventory_log_histories');
        } else {
            $model = DB::table('v2_warehouse_inventory_logs');
        }
        return $model->where([
            'commodity_id' => $commodityId,
            'warehouse_id' => $warehouseId,
        ]);
    }

    /**
     * @param $type
     * @return \Illuminate\Support\Collection
     */
    private function getChangedCommodity($type)
    {
        if ($type == 'bulk') {
            $table = BulkWarehouseInventoryLog::class;
        } else {
            $table = WarehouseInventoryLog::class;
        }
        return $table::query()->select(['commodity_id', 'warehouse_id'])
            ->where('created_at', '>', now()->subDay()->startOfDay())
            ->whereIn('event', [
                InventoryLog::EVENT_BULK_COMMODITY_STORAGE_CHANGE,
                InventoryLog::EVENT_COMMODITY_STORAGE_CHANGE,
                InventoryLog::EVENT_BULK_SCATTERED_CHANGE, //兼容老数据
            ])
            ->groupBy(['commodity_id', 'warehouse_id'])->get();
    }

    /**
     * @param $item
     * @return int
     */
    private function getLatestBeforeToday($item, $type)
    {
        $query = $this->getQueryByType($type, $item->commodity_id, $item->warehouse_id);
        $beforeLog = $query->where('created_at', '<', now()->subDay()->startOfDay())
            ->whereIn('event', [
                InventoryLog::EVENT_BULK_COMMODITY_STORAGE_CHANGE,
                InventoryLog::EVENT_COMMODITY_STORAGE_CHANGE,
                InventoryLog::EVENT_BULK_SCATTERED_CHANGE, //兼容老数据
            ])
            ->latest('id')->first();
        if (!$beforeLog) {
            $query = $this->getQueryByType($type, $item->commodity_id, $item->warehouse_id, true);
            $beforeLog = $query->latest('id')->first();
        }
        if ($beforeLog && $beforeLog->total_quantity) {
            return $beforeLog->total_quantity;
        } elseif ($beforeLog && $beforeLog->after_quantity) {
            return $beforeLog->after_quantity;
        } else {
            return 0;
        }
    }

    /**
     * @param $item
     * @return mixed
     * 统计今天该商品的变动数量
     */
    private function getChangedToday($item, $type): mixed
    {
        $query = $this->getQueryByType($type, $item->commodity_id, $item->warehouse_id);
        return $query->where('created_at', '>=', now()->subDay()->startOfDay())
            ->whereIn('event', [
                InventoryLog::EVENT_BULK_COMMODITY_STORAGE_CHANGE,
                InventoryLog::EVENT_COMMODITY_STORAGE_CHANGE,
                InventoryLog::EVENT_BULK_SCATTERED_CHANGE, // 兼容老数据
            ])
            ->get()->reduce(function (int $count, $item) {
                return $count + $item->add_quantity - $item->deduce_quantity;
            }, 0);
    }

    /**
     * @param $item
     * 获得当前最新的一条
     */
    private function getLatest($item, $type)
    {
        $query = $this->getQueryByType($type, $item->commodity_id, $item->warehouse_id);
        return $query->latest('id')->first();
    }

    private function check($type)
    {
        $changedCommodities = $this->getChangedCommodity($type);
        $totalCount = $changedCommodities->count();
        $errCount = 0;

        // 遍历所有变动商品
        $changedCommodities->each(function ($item) use ($type, &$errCount) {
            if ($type == 'bulk') {
                /** @var BulkCommodity $commodity */
                $commodity = BulkCommodity::withTrashed()->find($item->commodity_id);
                $currentCount = $commodity->warehouseMountedCountRealTime($item->warehouse_id);
            } else {
                /** @var Commodity $commodity */
                $commodity = Commodity::withTrashed()->find($item->commodity_id);
                $currentCount = $commodity->totalCountByWarehouse($item->warehouse_id);
            }
            // 今天之前的库存
            $beforeCount = $this->getLatestBeforeToday($item, $type);

            // 获得今天变动的数量
            // 注意：脚本运行时刻并非是每天零点，所以这里不设置截止时间，取到运行时刻的所有日志，因为要与运行时刻商品库存进行比较
            $changedCount = $this->getChangedToday($item, $type);

            $latest = $this->getLatest($item, $type);
            // 2.1 校验： 今天之前的数量 + 今天变动的数量 = 当前的库存数量
            if ($beforeCount + $changedCount != $currentCount) {
                $errCount += 1;
                $message = [
                    'commodity_id' => $commodity->id,
                    'warehouse_id' => $item->warehouse_id,
                    'before' => $beforeCount,
                    'changed' => $changedCount,
                    'current' => $currentCount,
                ];
                Helper::writeLog('inventory-check-2', $message);
            } elseif ($latest->after_quantity != $currentCount) {
                // 2.2 当前最新的一条变动记录 与 当前库存对比
                $errCount += 1;
                $message = [
                    'type' => $type,
                    'commodity_id' => $commodity->id,
                    'warehouse_id' => $item->warehouse_id,
                    'latest' => $latest,
                    'changed' => $changedCount,
                    'current' => $currentCount,
                ];
                Helper::writeLog('inventory-check-2', $message);
            }
        });

        return [$totalCount, $errCount];
    }

    public function handle(): void
    {
        //根据配置切换到主从DB，读自动到从库，写自动到主库
        Helper::switchReadDatabase(true);

        list($bulkTotalCount, $bulkErrCount) = $this->check('bulk');
        list($commodityTotalCount, $commodityErrCount) = $this->check('commodity');
        $yesterday = now()->subDay()->toDateString();
        $message = "$yesterday 商品出入库校验：\n";
        $message .= "大宗商品，共：$bulkTotalCount 个商品库存变化, 其中当前库存与变动不匹配：$bulkErrCount 条\n";
        $message .= "小包商品，共：$commodityTotalCount 个商品库存变化, 其中当前库存与变动不匹配：$commodityErrCount 条\n";
        $level = $bulkErrCount == 0 && $commodityErrCount == 0 ? Feishu::LEVEL_INFO : Feishu::LEVEL_ERROR;
        Feishu::sendNotifyText($message, $level, [
            Feishu::TAG_STORAGE,
        ]);
    }
}
