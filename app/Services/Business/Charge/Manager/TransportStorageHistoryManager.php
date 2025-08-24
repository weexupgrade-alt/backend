<?php

namespace App\Services\Business\Charge\Manager;

use App\Exceptions\ChargeException;
use App\Helper;
use App\InboundOrder;
use App\InventoryLog;
use App\Jobs\Charge\CompareChargeJob;
use App\Services\Business\Charge\ChargeItem;
use App\Services\Business\Charge\Schedule\ScheduleServer;
use App\Services\Internal\Notify\Feishu;
use App\Services\Internal\UserPanel\UserPanelService;
use App\Warehouse;
use App\WarehouseStorage;
use App\WarehouseStorageBox;
use App\WarehouseStorageBoxCommodity;
use App\WarehouseStorageHistory;
use Carbon\Carbon;

// @codingStandardsIgnoreStart
class TransportStorageHistoryManager extends ChargeManager
{
    public const PACKAGE_NAME_TRANSPORT_STORAGE = 'transport_storage';

    private $chargeBusyPerBox = 0.1;

    private $today;

    // 执行扣费的周期(天)
    private $costTerm = 1;
    private $chargePerBox = 0.1;  /** @phpstan-ignore-line */

    private $containerId = null;
    private $boxIds = [];
    public $newMessage = [];

    public static function getAllChargeables()
    {
        $query = WarehouseStorageHistory::query()
            ->where('next_paid_at', '<=', Carbon::now())
            ->where(function ($query) {
                $types = [WarehouseStorage::TYPE_TRANSPORT_BOX, WarehouseStorage::TYPE_TRANSPORT_TRUCK];
                return $query->whereRaw('released_at is null and (type = ? or type = ?)', $types);
            });

        /*if ($getCount) {
            return $query->count();
        }*/

        return $query->get();
    }

    public function __construct(WarehouseStorageHistory $currentStorage)
    {
        // 大宗储位，转运，按每箱固定N美金收费
        $this->chargeable = $currentStorage;
        $this->today = Carbon::now();

        if ($this->isBoundSchedule()) {
            return;
        }

        $this->containerId = $currentStorage->container_id;
        $this->boxIds = WarehouseStorageBox::where('container_id', $this->containerId)->pluck('id');

        if (!$this->chargeable->isTransport()) {
            throw new ChargeException("Bulk storage charge of box must be from transport container.");
        }
    }

    private function lastPaidAt()
    {
        $scheduleDate = $this->meta['schedule_date'] ?? $this->scheduleService->getScheduleDate();
        return Carbon::parse($scheduleDate . ' ' . ScheduleServer::PAID_AT_STATIC_TIME);
    }

    private function nextPaidAt()
    {
        return $this->lastPaidAt()->addDays($this->costTerm);
    }

    private function refreshPaidAt()
    {
        $this->chargeable->last_executed_at = $this->today;
        $this->chargeable->last_paid_at = $this->lastPaidAt();
        $this->chargeable->next_paid_at = $this->nextPaidAt();
        $this->chargeable->save();
    }

    private function getWarehouseCode()
    {
        $warehouse = Warehouse::singleton($this->meta['warehouse_id']);
        return $warehouse->code;
    }

    public function chargeItemsPeriodicallyParallel()
    {
        return collect([
            $this->getStorageCharge(),
            $this->extraCharge(),
        ])->filter(function ($item, $key) {
            return $item && $item->base() > 0;
        })->toArray();
    }
    public function chargeItemsPeriodically()
    {
        // TODO 替换时要把时间限制打开
        $lastExecuted = $this->chargeable->last_executed_at;
        if ($lastExecuted && Carbon::parse($lastExecuted)->diffInHours($this->today) < 12) {
            throw new ChargeException("last_paid_at was executed in 12 hours.");
        }

        $releasedAt = $this->chargeable->released_at;
        if ($releasedAt) {
            throw new ChargeException("released_at bulk storage found..");
        }

        // 开始计仓储费的时间 = 开始占用储位的时间 + 免租期
        $startPaidAt = Carbon::parse($this->chargeable->held_at)->startOfHour();

        $totalMountedCount = WarehouseStorageBoxCommodity::whereIn('box_id', $this->boxIds)->get()->filter(function ($item, $key) {
            return $item->mounted_count >= 0;
        })->sum("mounted_count");

        if (count($this->boxIds) > 0 && $totalMountedCount <= 0) {
            throw new ChargeException("bulk storage has box and item total mounted count is 0");
        }

        // 查询当前在占据的储位下依然存放的箱子tracking；因为是转运储位，其tracking应必然包含头程号；
        $warehouseEntryId = "";
        $currentBoxesCollect = WarehouseStorageBox::query()->where('container_id', $this->containerId)->get()->pluck('tracking_no')->unique();
        if ($currentBoxesCollect->count() == 1) {
            $first = $currentBoxesCollect->first();
            if (starts_with($first, 'bulk_warehouse_entry-BA')) {
                $warehouseEntryId = substr($first, 21);
            } elseif (starts_with($first, InventoryLog::CHANGE_METHOD_WARE_HOUSE_ENTRY . '-' . InboundOrder::orderIdPrefix())) {
                //大宗小包合并增加新的tracking格式：warehouse-entry-A810842011100001
                $maxLen = strlen(InventoryLog::CHANGE_METHOD_WARE_HOUSE_ENTRY) + 1;
                $warehouseEntryId = substr($first, $maxLen);
            } elseif (starts_with($first, InventoryLog::CHANGE_METHOD_WARE_HOUSE_ENTRY . '-BA')) {
                //由于历史数据存在问题所以还存在tracking格式：warehouse-entry-BA810842011100001
                $warehouseEntryId = substr($first, strlen(InventoryLog::CHANGE_METHOD_WARE_HOUSE_ENTRY) + 1);
            }
        }

        $service = app('user_panel');

        $boxCount = count($this->boxIds);
        $warehouseCode = $this->getWarehouseCode();
        $warehouseId = $this->meta['warehouse_id'];
        $currency = Warehouse::getCurrencyForWarehouseId($warehouseId);
        $containerId = $this->chargeable->container->join_container_id;
        $putOnDays = $this->chargeable->putOnDays();
        // 计费需要计算的额外参数
        $extraParam = [
            'box_count' => $boxCount,
            'put_on_days' => $putOnDays,
            'warehouse_code' => $warehouseCode,
            'inbound_order_id' => $warehouseEntryId,
            'start_paid_at' => $startPaidAt->format('Y-m-d'),
            'container_id' => $containerId,
            'chargeable_id' => (string)$this->chargeable->id,
            'chargeable_class' => get_class($this->chargeable),
        ];
        $packageTable = $service->getChargePackages(
            self::PACKAGE_NAME_TRANSPORT_STORAGE,
            UserPanelService::PACKAGE_TYPE_STORAGE,
            UserPanelService::CHARGE_TYPE_PERIODICALLY,
            $currency,
            $this->chargeable->user_id,
            $warehouseId,
            $extraParam
        );
        collect($packageTable)->map(function ($item) {
            $tmp = $item->toArray();
            $this->newMessage[] = data_get($tmp, 'logMeta.message');
            $this->engMessage[] = data_get($tmp, 'logMeta.eng_message');
        });
        $priceTable = collect($packageTable)->filter(function ($item, $key) {
            return $item && $item->base() > 0;
        })->toArray();

        return $priceTable;
    }
    public function doChargeSuccess()
    {
        $this->setMeta(['schedule_date' => $this->scheduleService->getScheduleDate()]);
        CompareChargeJob::dispatch($this->chargeable, $this->totalPrice(), $this->meta())->onQueue('compare-charge');
    }

    public function executeChargePeriodically()
    {
        $meta = $this->priceTable();
        $totalPrice = $this->totalPrice();
        if (count($this->newMessage) > 0) {
            $message = implode(";", array_unique($this->newMessage));
        } else {
            $message = '仓库' . $this->getWarehouseCode() . ' 大宗储位仓租扣费' . $this->chargeable->container->join_container_id;
        }
        $meta['eng_message'] = implode(";", array_unique($this->engMessage));
        return $this->executeAtomicCharge($totalPrice, $message, null, null, $meta, true);
    }

    protected function subDoChargeBefore()
    {
        $this->refreshPaidAt();
    }

    public function getStorageCharge()
    {
        $lastExecuted = $this->chargeable->last_executed_at;
        if ($lastExecuted && Carbon::parse($lastExecuted)->diffInHours($this->today) < 12) {
            // throw new ChargeException("last_paid_at was executed in 12 hours.");
        }

        $releasedAt = $this->chargeable->released_at;
        if ($releasedAt) {
            throw new ChargeException("released_at bulk storage found..");
        }

        // 开始计仓储费的时间 = 开始占用储位的时间 + 免租期
        $startPaidAt = Carbon::parse($this->chargeable->held_at)->startOfHour();

        // 当下扣费提前收取的费用周期 = 上次扣费的周期结束日期开始，加 costTerm 天，到下次扣费周期的开始日期结束
        $this->meta["nextFeeStartedAt"] = $this->lastPaidAt()->format('Y-m-d');
        $this->meta["nextFeeEndedAt"] = $this->nextPaidAt()->format('Y-m-d');

        $totalMountedCount = WarehouseStorageBoxCommodity::whereIn('box_id', $this->boxIds)->get()->filter(function ($item, $key) {
            return $item->mounted_count >= 0;
        })->sum("mounted_count");

        if (count($this->boxIds) > 0 && $totalMountedCount <= 0) {
            throw new ChargeException("bulk storage has box and item total mounted count is 0");
        }

        // 查询当前在占据的储位下依然存放的箱子tracking；因为是转运储位，其tracking应必然包含头程号；
        $warehouseEntryId = null;
        $currentBoxesCollect = WarehouseStorageBox::query()->where('container_id', $this->containerId)->get()->pluck('tracking_no')->unique();
        if ($currentBoxesCollect->count() == 1) {
            $first = $currentBoxesCollect->first();
            if (starts_with($first, 'bulk_warehouse_entry-BA')) {
                $warehouseEntryId = substr($first, 21);
            } elseif (starts_with($first, InventoryLog::CHANGE_METHOD_WARE_HOUSE_ENTRY . '-' . InboundOrder::orderIdPrefix())) {
                //大宗小包合并增加新的tracking格式：warehouse-entry-A810842011100001
                $maxLen = strlen(InventoryLog::CHANGE_METHOD_WARE_HOUSE_ENTRY) + 1;
                $warehouseEntryId = substr($first, $maxLen);
            } elseif (starts_with($first, InventoryLog::CHANGE_METHOD_WARE_HOUSE_ENTRY . '-BA')) {
                //由于历史数据存在问题所以还存在tracking格式：warehouse-entry-BA810842011100001
                $warehouseEntryId = substr($first, strlen(InventoryLog::CHANGE_METHOD_WARE_HOUSE_ENTRY) + 1);
            }
        }

        // 转运大宗储位，仓租按箱收取
        // 之前暂定为一箱 0.1 美金 现在改为根据库龄来收取租金
        // 获取当前库龄所处的价格区间
        $chargePrBoxPrice = $this->chargeable->getCurrentPrice();
        $charge = $chargePrBoxPrice * count($this->boxIds);

        $logMeta = [
            'last_executed_at' => $this->today,
            'last_paid_at' => $this->lastPaidAt(),
            'next_paid_at' => $this->nextPaidAt(),
            'start_paid_at' => $startPaidAt,
            'diff_in_hours' => $this->lastPaidAt()->diffInHours($startPaidAt),
            'meta' => $this->meta,
            'container_id' => $this->containerId,
            'box_count' => count($this->boxIds),
            'originPrice' => $chargePrBoxPrice,
            'charge' => $charge,
        ];
        Helper::WriteLog('bulk-storage-charge', "大宗储位: {$this->containerId}" . "计费明细:" . json_encode($logMeta, JSON_UNESCAPED_SLASHES));

        if ($warehouseEntryId) {
            $warehouseEntryId = $warehouseEntryId . ', ';
        } else {
            \App\Services\Internal\Notify\Feishu::sendNotifyText('WarehouseStorage ID ' . $this->containerId . ' 当前关联的箱子未查到头程号...', Feishu::LEVEL_WARN, [
                Feishu::TAG_BULK_OUTBOUND_ORDER, Feishu::TAG_STORAGE
            ]);
        }
        $this->newMessage[] = "储位:{$this->chargeable->container->join_container_id}, 在{$this->getWarehouseCode()}, {$warehouseEntryId}数量:" . count($this->boxIds) . ", 仓租:{$charge}";

        return new ChargeItem(static::getChargeName('CHARGE_NAME_STORAGE'), $charge, [
            'discount' => [
                'value' => $this->chargeable->getStorageChargeDiscount(),
                'operator' => "*"
            ]
        ], [], $logMeta);
    }

    /**
     * 旺季附加费
     * @todo 2024-11-30 旺季仓储费的计费逻辑这部分可能有问题 需要再确认
     * @return ChargeItem|null
     */
    public function extraCharge()
    {
        $busyTime = $this->getChargeManagerBusyTimeConfig();
        if (count($busyTime) != 2) {
            return null;
        }
        if (!$this->today->isBetween($busyTime[0], $busyTime[1])) {
            return null;
        }

        $charge = $this->chargeBusyPerBox * count($this->boxIds);
        Helper::WriteLog('bulk-storage-charge', "大宗储位: {$this->containerId} , 箱子数量:{count($this->boxIds)},旺季附加费:{$charge}");

        $this->newMessage[] = "旺季附加费:{$charge}";
        return new ChargeItem(static::getChargeName('CHARGE_NAME_STORAGE_BUSY_SEASON_ADDITIONAL'), $charge, [
            'discount' => [
                'value' => $this->chargeable->getStorageBusySeasonAddtionChargeDiscount(),
                'operator' => "*"
            ]
        ]);
    }
}
// @codingStandardsIgnoreEnd
