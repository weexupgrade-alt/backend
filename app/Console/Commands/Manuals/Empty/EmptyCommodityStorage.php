<?php

namespace App\Console\Commands\Manuals\Empty;

use App\Commodity;
use App\CommodityDiscard;
use App\Helper;
use App\InventoryLog;
use App\Jobs\SfExpress\SfCustomerLabelOrderDeleteStatus;
use App\Jobs\SfExpress\SfTransferOrderDeleteStatus;
use App\Jobs\Temu\CustomerLabelOrderDeleteStatus;
use App\Jobs\Temu\OrderDeleteStatus;
use App\Jobs\Tiktok\CustomerLabelOrderRequestCancel;
use App\Jobs\Tiktok\OrderRequestCancel;
use App\Models\WarehouseStorageCommodityBacklog;
use App\Models\WarehouseStorageTask;
use App\OutboundOrder;
use App\Providers\AppServiceProvider;
use App\ReturnPlanEntryError;
use App\Services\Business\Inventory\Logger\WarehousePutAwayLogBuilder;
use App\Services\Internal\UserPanel\UserPanelService;
use App\ShippingOrder;
use App\Warehouse;
use App\WarehouseStorage;
use App\WarehouseStorageBox;
use App\WarehouseStorageBoxCommodity;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

// @codingStandardsIgnoreStart
class EmptyCommodityStorage extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'manuals:empty:commodity-storage {--save=0} {--disableuser}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '清空产品所有库存';

    private const LOG_FILE = 'empty-commodity-storage';

    /**
     * 方便单元测试,无其它用处
     * @var array
     */
    public array $userIds = [];

    /**
     * Create a new command instance.
     *
     * @return void
     */
    public function __construct()
    {
        parent::__construct();
    }

    private function infoAndLog(string $message): void
    {
        $this->line($message);
        \App\Helper::writeLog(self::LOG_FILE, $message);
    }

    /**
     * Execute the console command.
     *
     * @return mixed
     */
    public function handle()
    {
        $userIds = [];
        $warehouseIds = [];
        //$this->userIds方便单元测试,无其它用处
        if (!empty($this->userIds)) {
            $userIds = $this->userIds;
        }
        $save = intval($this->option('save'));

        try {
            $warehouseIds = $warehouseIds ?: Warehouse::columnList('id');

            // 废弃非完成的订单
            foreach ($warehouseIds as $warehouseId) {
                $orders = \App\OutboundOrder::query()
                    ->whereNotIn('state', [OutboundOrder::STATE_FINISHED])
                    ->where('warehouse_id', $warehouseId)
                    ->whereIn('user_id', $userIds)
                    ->get();
                foreach ($orders as $order) {
                    if ($save !== 0) {
                        $this->infoAndLog("Delete order: " . json_encode([
                                "id" => $order->id,
                                "orderId" => $order->orderId,
                                "user_id" => $order->user_id,
                                "state" => $order->state,
                                "warehouse_id" => $order->warehouse_id,
                            ]));
                        if ($order->isTemuOrder()) {
                            if (!$order->isSmallOrder()) {
                                CustomerLabelOrderDeleteStatus::dispatch($order, $order->state, $order->state, Helper::getCurrentRequestUUidAndUserAndRoleName())->onQueue('temu:bulk-order-admin-delete-status')->afterCommit();
                            } else {
                                OrderDeleteStatus::dispatch($order, $order->state, $order->state, Helper::getCurrentRequestUUidAndUserAndRoleName())->onQueue('temu:order-admin-delete-status')->afterCommit();
                            }
                        } elseif ($order->isTiktokOrder()) {
                            if (!$order->isSmallOrder()) {
                                CustomerLabelOrderRequestCancel::dispatch($order, Helper::getCurrentRequestUUidAndUserAndRoleName())->onQueue('tiktok:bulk-order-request-cancel')->afterCommit();
                            } else {
                                OrderRequestCancel::dispatch($order, Helper::getCurrentRequestUUidAndUserAndRoleName())->onQueue('tiktok:order-request-cancel')->afterCommit();
                            }
                        } elseif ($order->isSfOrder()) {
                            /** @psalm-suppress UndefinedMagicPropertyFetch */
                            if ($order->order_type == ShippingOrder::TYPE_CUSTOMER_LABEL) {
                                SfCustomerLabelOrderDeleteStatus::dispatch($order, $order->state, $order->state, Helper::getCurrentRequestUUidAndUserAndRoleName())
                                    ->onQueue('sf-express:customer-label-order-admin-delete-status')->afterCommit();
                            } elseif ($order->isTransfer()) {
                                SfTransferOrderDeleteStatus::dispatch($order, $order->state, $order->state, Helper::getCurrentRequestUUidAndUserAndRoleName())
                                    ->onQueue('sf-express:transfer-order-admin-delete-status')->afterCommit();
                            }
                        } else {
                            $order->delete();
                        }
                    } else {
                        $this->infoAndLog("Found order: " . json_encode([
                                "id" => $order->id,
                                "orderId" => $order->orderId,
                                "user_id" => $order->user_id,
                                "state" => $order->state,
                                "warehouse_id" => $order->warehouse_id,
                            ]));
                    }
                }
            }

            //异常货物
            foreach ($userIds as $userId) {
                $returnPlanErrors = ReturnPlanEntryError::where('user_id', $userId)->get();
                $this->infoAndLog('==> ' . $userId . ' Found return plan entry errors ' . count($returnPlanErrors) . '...');

                if ($save !== 0) {
                    foreach ($returnPlanErrors as $returnPlanError) {
                        $returnPlanError->delete();
                        $this->infoAndLog('ReturnPlanError: ' . $returnPlanError->barcode . '[' . $returnPlanError->count . ']' . ' cleared...');
                    }
                }
            }

            // 执行
            foreach ($userIds as $userId) {
                foreach ($warehouseIds as $warehouseId) {
                    //清转运库存
                    $storages = WarehouseStorage::where('warehouse_id', $warehouseId)->where('user_id', $userId)->where("is_transport", true)->get();
                    if (count($storages) > 0) {
                        $this->infoAndLog('==> ' . $userId . ' Found storages is_transport=true ' . '[' . $warehouseId . '] ' . count($storages) . '...');
                    }
                    if ($save !== 0) {
                        /** @var WarehouseStorage $storage */
                        foreach ($storages as $storage) {
                            //开启事务
                            DB::transaction(function () use ($storage, $warehouseId) {
                                $storageArea = $storage->storage_area;
                                /** @var WarehouseStorageBox $box */
                                foreach ($storage->storageBoxes as $box) {
                                    /** @var WarehouseStorageBoxCommodity $item */
                                    foreach ($box->items as $item) {
                                        //只有库存数>0才需要清库存
                                        if ($item->mounted_count <= 0) {
                                            continue;
                                        }
                                        $commodity = Commodity::query()->where('id', $item->commodity_id)->firstOrFail();
                                        $beforeQuantity = $commodity->warehouseMountedCountRealTime($warehouseId);
                                        $count = $item->mounted_count;
                                        $beforeMaxCount = $storage->maxcount;
                                        $afterMaxCount = $storage->maxcount;
                                        $container = $storage->refresh();
                                        $containerType = $storage->container_type;
                                        $this->infoAndLog(json_encode($storage->getAttributes()));
                                        $item->mounted_count = 0;
                                        $item->save();

                                        //写入出入库日志
                                        $this->warehouseInventoryLogger(
                                            $storageArea,
                                            $item,
                                            $beforeQuantity,
                                            $count,
                                            "manuals:empty:commodity-storage",
                                            $beforeMaxCount,
                                            $afterMaxCount,
                                            $container,
                                            $containerType
                                        );

                                        $box->tryRelease();
                                    }
                                    $storage->tryRelease();
                                }
                                $this->infoAndLog('WarehousesStorage: ' . $storage->container_id . '[' . $warehouseId . ']' . ' cleared...');
                            });
                        }
                    }

                    $commodities = Commodity::where('user_id', $userId)->get();
                    if (count($commodities) > 0) {
                        $this->infoAndLog('==> ' . $userId . ' Found commodities ' . '[' . $warehouseId . '] ' . count($commodities) . '...');
                    }
                    //待办任务处理
                    $this->backlogAndTask($save, $warehouseId, $commodities);
                    //清非转运库存
                    foreach ($commodities as $commodity) {
                        $commodityId = $commodity->id;
                        $storages = WarehouseStorage::where('warehouse_id', $warehouseId)
                            ->where('commodity_id', $commodityId)
                            ->where("is_transport", false)
                            ->get();
                        if (count($storages) > 0) {
                            $this->infoAndLog($commodityId . '[' . $warehouseId . ']' . ' find storages is_transport=false ' . count($storages) . '...');
                        }
                        if ($save !== 0) {
                            /** @var WarehouseStorage $storage */
                            foreach ($storages as $storage) {
                                //开启事务
                                DB::transaction(function () use ($storage, $warehouseId) {
                                    $storageArea = $storage->storage_area;
                                    /** @var WarehouseStorageBox $box */
                                    foreach ($storage->storageBoxes as $box) {
                                        /** @var WarehouseStorageBoxCommodity $item */
                                        foreach ($box->items as $item) {
                                            //只有库存数>0才需要清库存
                                            if ($item->mounted_count <= 0) {
                                                continue;
                                            }
                                            $commodity = Commodity::query()->where('id', $item->commodity_id)->firstOrFail();
                                            $beforeQuantity = $commodity->warehouseMountedCountRealTime($warehouseId);
                                            $count = $item->mounted_count;
                                            $beforeMaxCount = $storage->maxcount;
                                            $afterMaxCount = $storage->maxcount;
                                            $container = $storage->refresh();
                                            $containerType = $storage->container_type;
                                            $this->infoAndLog(json_encode($storage->getAttributes()));
                                            $item->mounted_count = 0;
                                            $item->save();

                                            //写入出入库日志
                                            $this->warehouseInventoryLogger(
                                                $storageArea,
                                                $item,
                                                $beforeQuantity,
                                                $count,
                                                "manuals:empty:commodity-storage",
                                                $beforeMaxCount,
                                                $afterMaxCount,
                                                $container,
                                                $containerType
                                            );

                                            $box->tryRelease();
                                        }
                                        $storage->tryRelease();
                                    }
                                    $this->infoAndLog('WarehousesStorage: ' . $storage->container_id . '[' . $warehouseId . ']' . ' cleared...');
                                });
                            }
                        }
                    }

                    if ($save !== 0) {
                        foreach ($commodities as $commodity) {
                            $w = $commodity->warehouses()->where('warehouse_id', $warehouseId)->lockForUpdate()->first();
                            if (!$w) {
                                continue;
                            }

                            $w->total_mounted_count = 0;
                            $w->save();

                            $commodity->state = 'disabled';
                            $commodity->save();
                        }
                    }
                }

                if ($this->option('disableuser')) {
                    $service = new UserPanelService();
                    $service->changeUserStatus($userId, 'disabled');
                    $this->infoAndLog('==> ' . $userId . ' user disabled...');
                }
            }
        } finally {
            AppServiceProvider::appBusinessEnd();
        }
    }

    /**
     * 出库日志记录
     * @param $storageArea
     * @param WarehouseStorageBoxCommodity $storageCommodity
     * @param int $beforeQuantity
     * @param int $count
     * @param string $remark
     * @param int|null $beforeMaxCount
     * @param int|null $afterMaxCount
     * @param WarehouseStorage $container
     * @param string $containerType
     * @return bool
     */
    private function warehouseInventoryLogger(
        $storageArea,
        WarehouseStorageBoxCommodity $storageCommodity,
        int $beforeQuantity,
        int $count,
        string $remark,
        int|null $beforeMaxCount,
        int|null $afterMaxCount,
        WarehouseStorage $container,
        string $containerType
    ): bool {
        // 记录出入库日志
        $log = WarehousePutAwayLogBuilder::getInstance();
        $log->setStorageArea($storageArea);
        $log->setWarehousesStorageCommodity($storageCommodity);
        $log->setChangeMethod(InventoryLog::CHANGE_EMPTY_COMMODITY_STORAGE);
        $log->setBeforeQuantity($beforeQuantity);
        $log->setDeduceQuantity($count);
        $log->setRemark($remark);
        $log->setBeforeMaxCount($beforeMaxCount ?? 0);
        $log->setAfterMaxCount($afterMaxCount ?? 0);
        $log->setContainerType($containerType);
        $log->setEvent(InventoryLog::EVENT_COMMODITY_STORAGE_CHANGE);
        $log->setContainerId($container->id);
        $log->setMeta([]);
        $log->saveLog();
        return true;
    }

    /**
     * 批量处理多个商品的库存锁定任务
     * @param int $save
     * @param int $warehouseId
     * @param $commodity
     * @return void
     */
    public function backlogAndTask(int $save, int $warehouseId, $commodity): void
    {
        $commodityIds = $commodity->pluck("id")->toArray();
        //查找用户是否有存在未完成的backlogs任务
        $backlogs = WarehouseStorageCommodityBacklog::query()
            ->where('warehouse_id', $warehouseId)
            ->whereIn("commodity_id", $commodityIds)
            ->where('status', WarehouseStorageCommodityBacklog::STATUS_DRAFT)
            ->get();
        if (count($backlogs) > 0) {
            $backlogsCommodityIds = $backlogs->pluck("commodity_id")->unique()->toArray();
            $this->infoAndLog(implode(",", $backlogsCommodityIds) . '[' . $warehouseId . ']' . ' find backlogs status=draft ' . count($backlogs) . '...');
        }
        //弃置是没有task任务的，其它任务都可以通过task任务去取消掉
        //出库单也没有task任务，且出库单会在上面直接处理和删除掉
        $draftSources = [
            WarehouseStorageCommodityBacklog::SOURCE_ORDER,//订单出库
            WarehouseStorageCommodityBacklog::SOURCE_COMMODITY_DISCARD, //弃置
        ];
        /**
         * @var WarehouseStorageCommodityBacklog $backInfo
         */
        foreach ($backlogs as $backInfo) {
            if (!in_array($backInfo->source, $draftSources)) {
                $task = WarehouseStorageTask::query()
                    ->where("id", $backInfo->source_id)
                    ->whereIn("status", [WarehouseStorageTask::STATUS_DRAFT, WarehouseStorageTask::STATUS_STARTING])
                    ->first();
                if ($task) {
                    if ($save !== 0) {
                        $task->runEvent('cancel');
                        $this->infoAndLog('==> cancel  WarehouseStorageCommodityBacklog.id:' . $backInfo->id . '|source:' . $backInfo->source . '|commodity_id:' . $backInfo->commodity_id . ' and task cancel...');
                    } else {
                        $this->infoAndLog('Found WarehouseStorageCommodityBacklog.id:' . $backInfo->id . '|source:' . $backInfo->source . '|commodity_id:' . $backInfo->commodity_id . ' task status is draft...');
                    }
                }
            } elseif ($backInfo->source == WarehouseStorageCommodityBacklog::SOURCE_COMMODITY_DISCARD) {
                //弃置任务取消
                $commodityDiscard = CommodityDiscard::query()
                    ->where('id', $backInfo->source_id)
                    ->whereIn("state", [CommodityDiscard::STATE_DRAFT, CommodityDiscard::STATE_CONFIRM])
                    ->first();
                if ($commodityDiscard) {
                    if ($save !== 0) {
                        $commodityDiscard->cancel();
                        $this->infoAndLog('==> cancel  WarehouseStorageCommodityBacklog.id:' . $backInfo->id . '|source:' . $backInfo->source . '|commodity_id:' . $backInfo->commodity_id . ' and CommodityDiscard cancel...');
                    } else {
                        $this->infoAndLog('Found WarehouseStorageCommodityBacklog.id:' . $backInfo->id . '|source:' . $backInfo->source . '|commodity_id:' . $backInfo->commodity_id . ' CommodityDiscard status is draft...');
                    }
                }
            }
        }

        //同区转移只存在task表数据
        $commodityTransferTasks = WarehouseStorageTask::query()
            ->where('warehouse_id', $warehouseId)
            ->whereIn("commodity_id", $commodityIds)
            ->where('source_type', WarehouseStorageTask::SOURCE_COMMODITY_TRANSFER)
            ->whereIn('status', [WarehouseStorageTask::STATUS_DRAFT, WarehouseStorageTask::STATUS_STARTING])
            ->get();
        if (count($commodityTransferTasks) > 0) {
            $tasksCommodityIds = $backlogs->pluck("commodity_id")->unique()->toArray();
            $this->infoAndLog(implode(",", $tasksCommodityIds) . '[' . $warehouseId . ']' . ' find commodity_transfer tasks status=draft ' . count($commodityTransferTasks) . '...');
        }
        //取消同区转移任务
        /**
         * @var WarehouseStorageTask $task
         */
        foreach ($commodityTransferTasks as $task) {
            if ($save !== 0) {
                $task->runEvent('cancel');
                $this->infoAndLog('==> cancel  tasks.id:' . $task->id . '|source:' . $task->source_type . '|commodity_id:' . $task->commodity_id . ' and task cancel...');
            } else {
                $this->infoAndLog('Found tasks.id:' . $task->id . '|source:' . $task->source_type . '|commodity_id:' . $task->commodity_id . ' task status is draft...');
            }
        }
    }
}
// @codingStandardsIgnoreEnd
