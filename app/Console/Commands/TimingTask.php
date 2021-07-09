<?php

namespace App\Console\Commands;

use App\Helper;
use App\WarehouseStorageRake;
use App\ReturnPlanEntryError;
use App\BulkOutboundOrder;
use App\BulkStorageHistory;
use App\Warehouse;
use App\Commodity;
use App\Exceptions\ChargeException;
use App\Services\Charge\Manager\ChargeManager;
use App\Services\Charge\Manager\FakeBulkStorageHistoryManager;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Console\Command;
use Carbon\Carbon;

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

    private function checkBulkLatePaymentCharge()
    {
        $orders = BulkOutboundOrder::query()
            ->where('state', BulkOutboundOrder::STATE_UNCHARGED)
            ->orWhere('state', BulkOutboundOrder::STATE_WAITING_FOR_SHIP)
            ->get();

        foreach ($orders as $order) {
            \DB::transaction(function () use ($order) {
                $chargeManager = $order->getChargeManager();
                $chargeManager->doCharge(ChargeManager::CHARGE_TERM_PERIODICALLY, true);
            });
        }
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
            }
        }
    }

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
                $chargeManager->doCharge(ChargeManager::CHARGE_TERM_PERIODICALLY, true);
            } catch (\Exception $ex) {
                Helper::WriteLog('bulk-storage-charge-15days', $ex->getTraceAsString());
            }
        }
    }

    private function check81197BulkStorageCharge()
    {
        $user = [
            'user_id' => 81197,
            'started_at' => '2021-03-03 00:00:00',
            'freeTrays' => 42, // 42个卡板以内不收费
            'volumePerTray' => 2, // 每个卡板放2立方米货物
        ];

        $commodities = Commodity::query()->withoutDisabled()->where('user_id', $user['user_id'])->get();
        $warehouses = Warehouse::all();
        $containerIdMap = [];

        foreach ($commodities as $commodity) {
            foreach ($warehouses as $warehouse) {
                $warehouseId = $warehouse->id;

                if (!isset($containerIdMap[$warehouseId])) {
                    $containerIdMap[$warehouseId] = 0;
                }

                $volumes = $commodity->volume('m');
                $count = $commodity->totalCountByWarehouse($warehouseId);
                $containerIdMap[$warehouseId] += $volumes * $count;

                Helper::WriteLog('fake-bulk-storage-charge-15days', json_encode([
                    'event' => 'calc-volume-amount-warehouse' . $warehouseId,
                    'commodityId' => $commodity->id,
                    'warehouseId' => $warehouseId,
                    'volumes' => $volumes,
                    'count' => $count,
                ]));
            }
        }

        $containerIdMap2 = [];
        foreach ($containerIdMap as $warehouseId => $volumes) {
            $calcTrays = floor($volumes / $user['volumePerTray']) - $user['freeTrays'];

            if ($calcTrays <= 0) {
                continue;
            }

            Helper::WriteLog('fake-bulk-storage-charge-15days', json_encode([
                'event' => 'calc-trays-warehouse' . $warehouseId,
                'warehouseId' => $warehouseId,
                'volumes' => $volumes,
                'calcTrays' => $calcTrays,
                'volumePerTray' => $user['volumePerTray'],
                'freeTrays' => $user['freeTrays'],
            ]));

            if (!isset($containerIdMap2[$warehouseId])) {
                $containerIdMap2[$warehouseId] = 0;
            }

            for ($i = 0; $i < $calcTrays; $i++) {
                $containerIdMap2[$warehouseId] += 1;
                $containerId = $containerIdMap2[$warehouseId];
                $fakeBulkStorage = 'TRK' . str_pad($containerId, 4, 0, STR_PAD_LEFT);

                Helper::WriteLog('fake-bulk-storage-charge-15days', json_encode([
                    'event' => 'calc-containerid-warehouse' . $warehouseId,
                    'containerId' => $fakeBulkStorage,
                    'userId' => $user['user_id'],
                    'startedAt' => $user['started_at'],
                    'warehouseId' => $warehouseId
                ]));

                $manager = new FakeBulkStorageHistoryManager($fakeBulkStorage, $user['user_id'], $user['started_at'], $warehouseId);
                $manager->doCharge(ChargeManager::CHARGE_TERM_PERIODICALLY, true);
            }
        }
    }

    private function check81473BulkStorageCharge()
    {
        $user = [
            'user_id' => 81473,
            'started_at' => '2021-01-16 00:00:00'
        ];

        $commodities = Commodity::query()->withoutDisabled()->where('user_id', $user['user_id'])->get();
        $warehouses = Warehouse::all();
        $containerIdMap = [];

        foreach ($commodities as $commodity) {
            foreach ($warehouses as $warehouse) {
                $warehouseId = $warehouse->id;

                if (!isset($containerIdMap[$warehouseId])) {
                    $containerIdMap[$warehouseId] = 0;
                }

                $totalCount = $commodity->totalCountByWarehouse($warehouseId);
                $storageCount = ceil($totalCount / 20);

                Helper::WriteLog('fake-bulk-storage-charge-15days', json_encode([
                    'event' => 'calc-total-count-warehouse' . $warehouseId,
                    'commodityId' => $commodity->id,
                    'warehouseId' => $warehouseId,
                    'totalCount' => $totalCount,
                    'storageCount' => $storageCount,
                ]));

                for ($i = 0; $i < $storageCount; $i++) {
                    // 只支持81473，多用户下，储位不能从0001开始分配，会重复使用
                    $containerIdMap[$warehouseId] += 1;
                    $containerId = $containerIdMap[$warehouseId];
                    $fakeBulkStorage = 'TRK' . str_pad($containerId, 4, 0, STR_PAD_LEFT);

                    Helper::WriteLog('fake-bulk-storage-charge-15days', json_encode([
                        'event' => 'calc-containerid-warehouse' . $warehouseId,
                        'containerId' => $fakeBulkStorage,
                        'userId' => $user['user_id'],
                        'startedAt' => $user['started_at'],
                        'warehouseId' => $warehouseId
                    ]));

                    $manager = new FakeBulkStorageHistoryManager($fakeBulkStorage, $user['user_id'], $user['started_at'], $warehouseId);
                    $manager->doCharge(ChargeManager::CHARGE_TERM_PERIODICALLY, true);
                }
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
        // 大宗储位 仓储费
        $this->checkBulkStorageCharge();
        // 特殊用户 以小包库存数/20 收取仓储费
        $this->check81473BulkStorageCharge();
        // 特殊用户
        $this->check81197BulkStorageCharge();
        // 大宗出库单 滞纳金
        $this->checkBulkLatePaymentCharge();
        // 异常货物 延迟处理费
        $this->checkReturnErrorHandleTimeoutCharge();
        // 超过1个月没使用的库存为0的小包流通储位自动清空
        $this->clearEmptyWarehouseRake();
    }
}
