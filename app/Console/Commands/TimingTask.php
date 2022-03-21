<?php

namespace App\Console\Commands;

use App\BulkCommodity;
use App\BulkStorageBox;
use App\BulkStorageBoxItem;
use App\BulkStorageHistory;
use App\BulkWarehouseStorage;
use App\Commodity;
use App\Exceptions\ChargeException;
use App\Exceptions\ChargeSchedules\ScheduleExistsException;
use App\Helper;
use App\ReturnPlanEntryError;
use App\Services\Charge\Manager\ChargeManager;
use App\Services\Charge\Schedule\ScheduleServer;
use App\User;
use App\WarehousesStorageCommodity;
use App\WarehouseStorageRake;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;

class TimingTask extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'timing-task:run';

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
            ->whereDate('created_at', '<=', Carbon::now()->subDays(5))
            ->get();

        foreach ($entryErrors as $entryError) {
            try {
                $entryError->doCharge([ChargeManager::CHARGE_NAME_HANDLE_TIMEOUT], ChargeManager::CHARGE_TERM_PERIODICALLY, true);
            } catch (ChargeException $ex) {
            } catch (\Exception $ex) {
                \Log::error($ex->getMessage());
                Helper::WriteLog('return-error-handle-timeout', $ex->getTraceAsString());
            }
        }
    }

    /**
     * (旧的)大宗储位计费
     */
    private function checkBulkStorageCharge()
    {
        $storages = BulkStorageHistory::query()
            ->where(function (Builder $query) {
                // 要扣储位费的储位应该是未释放的储位（released_at is null）或者已经释放的储位但释放时间离上次扣费时间超过15天，表示该储位至少有一轮费用没扣（released_at > last_paid_at + 15days）
                // 如果是后者，那么在执行补扣费时，不判断该储位还有没有货物，因为释放的储位必然是没货的。
                return $query->whereNull('released_at')
                    ->orWhere('released_at', '>', \DB::raw("last_paid_at + interval '15' day"));
            })
            ->where('next_paid_at', '<=', Carbon::now())
            ->get();

        foreach ($storages as $storage) {
            try {
                $chargeManager = $storage->getChargeManager();
                $chargeManager->setMeta(['warehouse_id' => $storage->container->warehouse_id,]);
                $chargeManager->doCharge(ChargeManager::CHARGE_TERM_PERIODICALLY, true);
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
        $storages = BulkStorageHistory::query()
            ->where(function ($query) {
                return $query->whereNull('released_at')
                    ->orWhere('released_at', '>', \DB::raw("last_paid_at + interval '15' day"));
            })->where('next_paid_at', '<=', Carbon::now())
            ->where('source', BulkWarehouseStorage::SOURCE_RETURN_PLAN_ENTRY)
            ->get();

        foreach ($storages as $storage) {
            try {
                $chargeManager = $storage->getChargeManager();
                $chargeManager->setMeta(['warehouse_id' => $storage->container->warehouse_id,]);
                $chargeManager->doCharge(ChargeManager::CHARGE_TERM_PERIODICALLY, true);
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
        $storages = BulkStorageHistory::query()
            ->where('type', BulkWarehouseStorage::TYPE_TRANSPORT_BOX)
            ->orWhere('type', BulkWarehouseStorage::TYPE_TRANSPORT_TRUCK)
            ->get();

        foreach ($storages as $storage) {
            try {
                $chargeManager = $storage->getChargeManager();
                $chargeManager->setMeta(['warehouse_id' => $storage->container->warehouse_id,]);
                $chargeManager->doCharge(ChargeManager::CHARGE_TERM_PERIODICALLY, true);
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
        $storages =  BulkStorageBoxItem::query()->whereHas('box.container.currentHistory', function ($query) {
            $types = [BulkWarehouseStorage::SOURCE_RETURN_PLAN_ENTRY, BulkWarehouseStorage::TYPE_BOX, BulkWarehouseStorage::TYPE_TRUCK];
            return $query->whereRaw('released_at is null and source != ? and (type = ? or type = ?)', $types);
        })->get();

        foreach ($storages as $storage) {
            try {
                $chargeManager = $storage->getChargeManager();
                $chargeManager->setMeta(['warehouse_id' => $storage->container->warehouse_id,]);
                $chargeManager->doCharge(ChargeManager::CHARGE_TERM_PERIODICALLY, true);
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
        $records = WarehousesStorageCommodity::where('count', '>', 0)->get();

        foreach ($records as $record) {
            try {
                $chargeManager = $record->getChargeManager();
                $chargeManager->setMeta(['warehouse_id' => $record->container->warehouse_id,]);
                $chargeManager->doCharge(ChargeManager::CHARGE_TERM_PERIODICALLY, true);
            } catch (\Exception $ex) {
                Helper::WriteLog('commodity-storage-charge-15days', $ex->getTraceAsString());
            }
        }
    }

    private function clearEmptyWarehouseRake()
    {
        $rakes = WarehouseStorageRake::query()
            ->where('count', 0)
            ->whereDate('updated_at', '<=', Carbon::now()->subDays(30))
            ->get();

        \DB::transaction(function () use ($rakes) {
            foreach ($rakes as $rake) {
                $rake->releaseContainer();
            }
        });
    }

    /**
     * Execute the console command.
     *
     * @return mixed
     */
    public function handle()
    {
        $this->checkCommodityCharge();
        $this->checkReturnBulkCharge();
        $this->checkBulkBoxCharge();
        $this->checkBulkBoxItemCharge();

        // 大宗储位 仓储费
        // $this->checkBulkStorageCharge();

        // 特殊用户 以小包库存数/20 收取仓储费
        // $this->check81473BulkStorageCharge();

        // 特殊用户
        // $this->check81197BulkStorageCharge();

        // 异常货物 延迟处理费
        $this->checkReturnErrorHandleTimeoutCharge();

        // 超过1个月没使用的库存为0的小包流通储位自动清空
        $this->clearEmptyWarehouseRake();
    }
}
