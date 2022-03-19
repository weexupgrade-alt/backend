<?php

namespace App\Console\Commands;

use App\BulkCommodity;
use App\BulkStorageBox;
use App\BulkStorageBoxItem;
use App\BulkStorageHistory;
use App\BulkWarehouseStorage;
use App\Commodity;
use App\Exceptions\ChargeException;
use App\Helper;
use App\ReturnPlanEntryError;
use App\Services\Charge\Manager\ChargeManager;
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
     * 退仓大宗储位计费
     */
    private function checkReturnBulkCharge()
    {
        /**
         * 新版的计费规则下，因为每天计费，那么应读取未释放的储位( released_at is null )
         * 及上一次(昨天)计费后，释放的储位
         */
        $storages = BulkStorageHistory::query()->where(function ($query) {
                return $query->whereNull('released_at')
                    ->orWhere('released_at', '>', \DB::raw("last_paid_at"));
            })->where('source', BulkWarehouseStorage::SOURCE_RETURN_PLAN_ENTRY)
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
     * 转运大宗储位计费
     */
    private function checkBulkBoxCharge()
    {
        //只计算转运的箱子
        $storages = BulkStorageBox::whereHas('container', function ($query) {
            return $query->where('type', BulkWarehouseStorage::TYPE_TRANSPORT_BOX)->orWhere('type', BulkWarehouseStorage::TYPE_TRANSPORT_TRUCK);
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
     * 大宗非转运储位计费
     */
    private function checkBulkBoxItemCharge()
    {

        //只计算非转运的 不含包退仓进来的
        $storages =  BulkStorageBoxItem::query()->whereHas('box.container.currentHistory', function ($query) {
                    return $query->whereRaw('released_at is null and source != ? and  (type = ? or type = ?)', [   BulkWarehouseStorage::SOURCE_RETURN_PLAN_ENTRY,BulkWarehouseStorage::TYPE_BOX, BulkWarehouseStorage::TYPE_TRUCK]);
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
     * 小包储位计费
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

    private function disabledCommodities()
    {
        $service = app('user_panel');
        $users = User::all();

        foreach ($users as $user) {
            \DB::transaction(function () use ($user, $service) {
                // 60天内未出货的小包产品
                $disabledCommodities = $service->getStatedProducts("disabled", $user->id, null, Commodity::class);
                $commodityIds = collect($disabledCommodities)->pluck("product_id");
                Helper::writeLog("sync-disabled-commodities", $user->id . " Try to disable commodity ids: " . json_encode($commodityIds));

                // 在任意仓库有储位占用的小包产品ID集合
                $hasCommodityStorageIds = Commodity::where('user_id', $user->id)
                    ->whereIn("id", $commodityIds)->where(function ($query) {
                        $query->whereHas("stacks", function ($q) {
                            $q->where("count", ">", 0);
                        })->orWhereHas("racks", function ($q) {
                            $q->where("count", ">", 0);
                        });
                    })
                    ->get()
                    ->pluck("id");
                Helper::writeLog("sync-disabled-commodities", $user->id . " Has commodity storage ids: " . json_encode($hasCommodityStorageIds));

                // 在可禁用产品中且无储位的，可以禁用
                Commodity::where('user_id', $user->id)
                    ->whereIn("id", $commodityIds)
                    ->whereNotIn("id", $hasCommodityStorageIds)
                    ->update(["state" => "disabled"]);

                // 60天内未出货的大宗产品
                $disabledBulkCommodities = $service->getStatedProducts("disabled", $user->id, null, BulkCommodity::class);
                $bulkCommodityIds = collect($disabledBulkCommodities)->pluck("product_id");
                Helper::writeLog("init-userpanel-data", "Try to disable bulk commodity ids: " . json_encode($bulkCommodityIds));

                // 在任意仓库有StorageCount的大宗产品ID集合
                $hasBulkCommodityStorageIds = BulkCommodity::where('user_id', $user->id)
                    ->whereIn("id", $commodityIds)
                    ->whereHas("warehouses", function ($query) {
                        $query->where("storage", ">", "0");
                    })
                    ->get()
                    ->pluck("id");
                Helper::writeLog("init-userpanel-data", "Has bulk commodity storage ids: " . json_encode($hasBulkCommodityStorageIds));

                // 在可禁用产品中且无储位的，可以禁用
                BulkCommodity::where('user_id', $user->id)
                    ->whereIn("id", $bulkCommodityIds)
                    ->whereNotIn("id", $hasBulkCommodityStorageIds)
                    ->update(["state" => "disabled"]);
            });
        }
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
//        $this->checkBulkStorageCharge();
        // 特殊用户 以小包库存数/20 收取仓储费
//        $this->check81473BulkStorageCharge();
        // 特殊用户
//        $this->check81197BulkStorageCharge();
        // 异常货物 延迟处理费
        $this->checkReturnErrorHandleTimeoutCharge();
        // 超过1个月没使用的库存为0的小包流通储位自动清空
        $this->clearEmptyWarehouseRake();
        // 禁用不活跃产品
        // $this->disabledCommodities();
    }
}
