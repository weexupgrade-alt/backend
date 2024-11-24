<?php

namespace App\Console\Commands\Sys;

use App\Exceptions\InventoryException;
use App\Exceptions\LogicException;
use App\Helper;
use App\ReturnPlanEntryError;
use App\Services\Charge\Manager\BulkStorageBoxItemManager;
use App\Services\Charge\Manager\BulkTransportStorageHistoryManager;
use App\Services\Charge\Manager\ChargeManager;
use App\Services\Charge\Manager\CommodityStorageManager;
use App\Services\Charge\Manager\ReturnBulkStorageHistoryManager;
use App\Services\Notify\Feishu;
use App\Services\Notify\NotifyServer;
use App\WarehouseStorageBoxCommodity;
use App\WarehouseStorageHistory;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class TimingTask extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'sys:timing-task-run';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '定时执行计划任务';

    /**
     * Create a new command instance.
     *
     * @return void
     */
    public function __construct()
    {
        parent::__construct();
    }

    private function checkReturnErrorHandleTimeoutCharge()
    {
        $entryErrors = ReturnPlanEntryError::query()
            ->where('state', ReturnPlanEntryError::STATE_WAITING_FOR_PROCESS)
            ->whereNotNull('user_id')
            ->whereDate('created_at', '<=', Carbon::now()->subDays(5))
            ->get();

        foreach ($entryErrors as $entryError) {
            try {
                $entryError->doCharge([ChargeManager::getChargeName('CHARGE_NAME_HANDLE_TIMEOUT')], ChargeManager::CHARGE_TERM_PERIODICALLY, true);
            } catch (\Exception $ex) {
                if (!$ex instanceof LogicException && !$ex instanceof InventoryException) {
                    NotifyServer::sendError(Helper::exceptionMsg($ex), [Feishu::TAG_EXCEPTION], Feishu::LEVEL_ERROR);
                }
                Log::error($ex->getMessage());
                Helper::WriteLog('return-error-handle-timeout', $ex->getTraceAsString());
            }
        }
    }

    /**
     * (旧的)大宗储位计费
     */
    private function checkBulkStorageCharge()
    {
        $storages = WarehouseStorageHistory::query()
            ->where(function (Builder $query) {
                // 要扣储位费的储位应该是未释放的储位（released_at is null）
                // 或者已经释放的储位但释放时间离上次扣费时间超过15天，
                // 表示该储位至少有一轮费用没扣（released_at > last_paid_at + 15days）
                // 如果是后者，那么在执行补扣费时，不判断该储位还有没有货物，因为释放的储位必然是没货的。
                return $query->whereNull('released_at')
                    ->orWhere('released_at', '>', DB::raw("last_paid_at + interval '15' day"));
            })
            ->where('next_paid_at', '<=', Carbon::now())
            ->get();

        foreach ($storages as $storage) {
            try {
                $chargeManager = $storage->getChargeManager();
                $chargeManager->setMeta(['warehouse_id' => $storage->container->warehouse_id]);
                $chargeManager->doCharge(ChargeManager::CHARGE_TERM_PERIODICALLY);
            } catch (\Exception $ex) {
                Helper::WriteLog('bulk-storage-charge-15days', $ex->getTraceAsString());
            }
        }
    }

    /**
     * 退仓大宗储位
     * 按旧版计算，每15日扣费15刀
     */
    private function checkReturnBulkCharge()
    {
        $storages = ReturnBulkStorageHistoryManager::getAllChargeables();

        foreach ($storages as $storage) {
            try {
                $chargeManager = $storage->getChargeManager();
                $chargeManager->setMeta(['warehouse_id' => $storage->container->warehouse_id]);
                $chargeManager->doCharge(ChargeManager::CHARGE_TERM_PERIODICALLY);
            } catch (\Exception $ex) {
                Helper::WriteLog('bulk-storage-charge-15days', $ex->getTraceAsString());
            }
        }
    }

    /**
     * 大宗「转运」「非退仓」储位
     * 注：转运储位其实一定是非退仓储位，因为只有头程来的储位才有是否转运的概念
     * 按固定金额/箱计算
     */
    private function checkBulkBoxCharge()
    {
        $storages = BulkTransportStorageHistoryManager::getAllChargeables();

        foreach ($storages as $storage) {
            try {
                $chargeManager = $storage->getChargeManager();
                $chargeManager->setMeta(['warehouse_id' => $storage->container->warehouse_id]);
                $chargeManager->doCharge(ChargeManager::CHARGE_TERM_PERIODICALLY);
            } catch (\Exception $ex) {
                Helper::WriteLog('bulk-storage-charge-15days', $ex->getTraceAsString());
            }
        }
    }

    /**
     * 大宗「非转运」「非退仓」储位
     * 按库龄和货型计算
     */
    private function checkBulkBoxItemCharge()
    {
        $storages =  BulkStorageBoxItemManager::getAllChargeables();

        foreach ($storages as $storage) {
            try {
                $chargeManager = $storage->getChargeManager();
                $chargeManager->setMeta(['warehouse_id' => $storage->container()->warehouse_id]);
                $chargeManager->doCharge(ChargeManager::CHARGE_TERM_PERIODICALLY);
            } catch (\Exception $ex) {
                Helper::WriteLog('bulk-storage-charge-15days', $ex->getTraceAsString());
            }
        }
    }

    /**
     * 小包储位
     * 按库龄和货型计算
     */
    private function checkCommodityCharge()
    {
        $records = CommodityStorageManager::getAllChargeables();

        foreach ($records as $record) {
            try {
                $chargeManager = $record->getChargeManager();
                $chargeManager->setMeta(['warehouse_id' => $record->warehouse_id]);
                $chargeManager->doCharge(ChargeManager::CHARGE_TERM_PERIODICALLY);
            } catch (\Exception $ex) {
                Helper::WriteLog('commodity-storage-charge-15days', $ex->getTraceAsString());
            }
        }
    }

    private function clearEmptyWarehouseStorageCommodities()
    {
        $storages = WarehouseStorageBoxCommodity::query()
            ->where('count', 0)
            ->whereDate('updated_at', '<=', Carbon::now()->subDays(30))
            ->get();

        foreach ($storages as $storage) {
            $storage->released_at = Carbon::now();
            $storage->save();
        }
    }

    /**
     * Execute the console command.
     *
     * @return mixed
     */
    public function handle()
    {
        //日常扣费。在使用扣费计划的情况时，不使用这里的方法
        //$this->checkCommodityCharge();
        //$this->checkReturnBulkCharge();
        //$this->checkBulkBoxCharge();
        //$this->checkBulkBoxItemCharge();

        // 大宗储位 仓储费
        // $this->checkBulkStorageCharge();

        // 特殊用户 以小包库存数/20 收取仓储费
        // $this->check81473BulkStorageCharge();

        // 特殊用户
        // $this->check81197BulkStorageCharge();

        // 异常货物 延迟处理费
        // $this->checkReturnErrorHandleTimeoutCharge();

        // 超过1个月没使用的库存为0的小包流通储位自动清空
        // $this->clearEmptyWarehouseStorageCommodities();
    }
}
