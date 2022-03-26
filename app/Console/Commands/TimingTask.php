<?php

namespace App\Console\Commands;

use App\BulkCommodity;
use App\Helper;
use App\WarehouseStorageRake;
use App\ReturnPlanEntryError;
use App\BulkOutboundOrder;
use App\BulkStorageHistory;
use App\Warehouse;
use App\Commodity;
use App\User;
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
                $manager->setMeta(['warehouse_id' => $warehouseId,]);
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
                    $manager->setMeta(['warehouse_id' => $warehouseId,]);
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

    // 自创建订单时间起，超过35天的缺货订单直接作废
    // FIXME 有bug
    private function clearOutOfStockOutboundOrdersForMoreThan35Days()
    {
        $warehouses = \App\Warehouse::all();
        $res = [];
        foreach ($warehouses as $warehouse) {
            $warehouseId = $warehouse->id;
            $orderIds = \App\OutboundOrder::select('outbound_orders.orderId', 'outbound_orders.id', 'outbound_orders.user_id', 'outbound_orders.shipping_channel_key')
                ->leftJoin('order_items', function ($join) {
                    $join->on('order_items.orderable_id', '=', 'outbound_orders.id')
                        ->where('orderable_type', '=', "App\OutboundOrder");
                })
                ->leftJoin('commodity_warehouses', function ($join) use ($warehouseId) {
                    $join->on('commodity_warehouses.commodity_id', '=', 'order_items.commodity_id')
                        ->where('commodity_warehouses.warehouse_id', $warehouseId);
                })
                ->leftJoin('warehouse_storage_rakes', function ($join) use ($warehouseId) {
                    $join->on('warehouse_storage_rakes.commodity_id', '=', 'order_items.commodity_id')
                        ->where('warehouse_storage_rakes.warehouse_id', $warehouseId);
                })
                ->leftJoin('warehouse_storage_stacks', function ($join) use ($warehouseId) {
                    $join->on('warehouse_storage_stacks.commodity_id', '=', 'order_items.commodity_id')
                        ->where('warehouse_storage_stacks.warehouse_id', $warehouseId);
                })
                ->whereIn('outbound_orders.state', [
                    \App\OutboundOrder::STATE_WAITING_FOR_SORT,
                ])
                ->where('outbound_orders.created_at', '<', '2021-09-01 00:00:00')
                ->where('order_items.count', '>', \DB::raw('COALESCE(warehouse_storage_stacks.count, 0) + COALESCE(warehouse_storage_rakes.count, 0) - COALESCE(commodity_warehouses.sorting_count, 0)'))
                ->groupBy(['outbound_orders.id'])->pluck('id');
            $res[$warehouseId] = $orderIds;
        }
        foreach ($res as $warehouseId => $ids) {
            foreach ($ids as $id) {
                $order = \App\OutboundOrder::where('id', $id)->where('state', \App\OutboundOrder::STATE_WAITING_FOR_SORT)->first();
                if (!$order) {
                    $this->line($warehouseId . ',' . $id . ',notfound');
                    continue;
                }
                try {
                    $order->delete();
                    $this->line($warehouseId . ',' . $order->id . ',' . $order->orderId . ',' . $order->created_at . ',deleted');
                } catch (\Exception $ex) {
                    $this->line($warehouseId . ',' . $order->id . ',' . $order->orderId . ',' . $order->created_at . ',' . $ex->getMessage());
                }
            }
        }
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
        // 大宗储位 仓储费
        $this->checkBulkStorageCharge();
        // 特殊用户 以小包库存数/20 收取仓储费
        //$this->check81473BulkStorageCharge();
        // 特殊用户
        //$this->check81197BulkStorageCharge();
        // 异常货物 延迟处理费
        $this->checkReturnErrorHandleTimeoutCharge();
        // 超过1个月没使用的库存为0的小包流通储位自动清空
        $this->clearEmptyWarehouseRake();
        // 禁用不活跃产品
        // $this->disabledCommodities();
    }
}
