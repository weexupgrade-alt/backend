<?php

namespace App\Console\Commands\Sys\Check;

use App\Commodity;
use App\Helper;
use App\InventoryLog;
use App\Services\Notify\Feishu;
use App\WarehouseInventoryLog;
use Illuminate\Console\Command;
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

    private function getQueryByType($commodityId, $warehouseId, $oldTable = false)
    {
        if ($oldTable) {
            //warehouse_inventory_log_history_2023 每2年分一次历史表，按年份来命名
            //下次分表warehouse_inventory_log_history_2025，包含：2023/2024年历史数据
            $model = DB::table('warehouse_inventory_log_history_2023');
        } else {
            $model = DB::table('warehouse_inventory_logs');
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
    private function getChangedCommodity()
    {
        $table = WarehouseInventoryLog::class;
        return $table::query()->select(['commodity_id', 'warehouse_id'])
            ->where('created_at', '>', now()->subDay()->startOfDay())
            ->where('created_at', '>', "2024-10-18 00:00:00")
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
    private function getLatestBeforeToday($item)
    {
        $query = $this->getQueryByType($item->commodity_id, $item->warehouse_id);
        $beforeLog = $query->where('created_at', '<', now()->subDay()->startOfDay())
            ->where('created_at', '>', "2024-10-18 00:00:00")
            ->whereIn('event', [
                InventoryLog::EVENT_BULK_COMMODITY_STORAGE_CHANGE,
                InventoryLog::EVENT_COMMODITY_STORAGE_CHANGE,
                InventoryLog::EVENT_BULK_SCATTERED_CHANGE, //兼容老数据
            ])
            ->latest('id')->first();

        if (!$beforeLog) {
            return 0;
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
    private function getChangedToday($item): mixed
    {
        $query = $this->getQueryByType($item->commodity_id, $item->warehouse_id);
        return $query->where('created_at', '>=', now()->subDay()->startOfDay())
            ->where('created_at', '>=', "2024-10-18 00:00:00")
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
    private function getLatest($item)
    {
        $query = $this->getQueryByType($item->commodity_id, $item->warehouse_id);
        return $query->latest('id')->first();
    }

    private function check()
    {
        $changedCommodities = $this->getChangedCommodity();
        $totalCount = $changedCommodities->count();
        $errCount = 0;

        // 遍历所有变动商品
        $changedCommodities->each(function ($item) use (&$errCount) {

            /** @var Commodity $commodity */
            $commodity = Commodity::withTrashed()->find($item->commodity_id);
            $currentCount = $commodity->warehouseMountedCountRealTime($item->warehouse_id);

            // 今天之前的库存
            $beforeCount = $this->getLatestBeforeToday($item);
            if ($beforeCount == 0) { // 兼容大宗小包合并记录
                return ;
            }

            // 获得今天变动的数量
            // 注意：脚本运行时刻并非是每天零点，所以这里不设置截止时间，取到运行时刻的所有日志，因为要与运行时刻商品库存进行比较
            $changedCount = $this->getChangedToday($item);

            $latest = $this->getLatest($item);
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

        list($commodityTotalCount, $commodityErrCount) = $this->check();
        $yesterday = now()->subDay()->toDateString();
        $message = "$yesterday 商品出入库校验：\n";
        $message .= "全部商品，共：$commodityTotalCount 个商品库存变化, 其中当前库存与变动不匹配：$commodityErrCount 条\n";
        $level = $commodityErrCount == 0 ? Feishu::LEVEL_INFO : Feishu::LEVEL_ERROR;
        Feishu::sendNotifyText($message, $level, [
            Feishu::TAG_STORAGE,
        ]);
    }
}
