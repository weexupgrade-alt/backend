<?php

namespace App\Services\Charge\Manager;

use App\WarehouseStorage;
use App\Exceptions\ChargeException;
use App\Services\Notify\Feishu;
use App\Helper;
use App\Services\Charge\ChargeItem;
use App\Services\UserPanel\UserPanelService;
use App\Warehouse;
use App\WarehouseStorageBox;
use App\WarehouseStorageBoxCommodity;
use App\WarehouseStorageHistory;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class OldReturnBulkStorageHistoryManager extends ChargeManager
{
    private $today;

    // 执行扣费的周期(天)
    private $costTerm;

    public $newMessage = [];
    public static function getAllChargeables()
    {
        $query = WarehouseStorageHistory::query()
            ->where('next_paid_at', '<=', Carbon::now())
            ->where(function ($query) {
                return $query->whereNull('released_at')
                    ->orWhere('released_at', '>', DB::raw("last_paid_at + interval '15' day"));
            })
            ->where('source', WarehouseStorage::SOURCE_RETURN_PLAN_ENTRY);

        /*if ($getCount) {
            return $query->count();
        }*/

        return $query->get();
    }

    public function __construct(WarehouseStorageHistory $currentStorage)
    {
        $this->chargeable = $currentStorage;
        $this->today = Carbon::now();
        $this->costTerm = 15;
    }

    private function lastPaidAt()
    {
        $date = Carbon::parse($this->chargeable->next_paid_at)->format('Y-m-d');
        return  Carbon::parse($date . ' ' . $this->scheduleService::PAID_AT_STATIC_TIME);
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

    public function chargeItemsPeriodically()
    {
        return collect([
            $this->getStorageCharge(),
        ])->filter(function ($item, $key) {
            return $item && $item->base() > 0;
        })->toArray();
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

        return $this->executeAtomicCharge($totalPrice, $message, null, null, $meta, true);
    }

    protected function subDoChargeBefore()
    {
        $this->refreshPaidAt();
    }

    // 退仓部分暂不考虑折扣
    // https://github.com/zipto/backend-app/issues/172#issuecomment-1001058669
    public function getStorageChargeDiscount()
    {
        return 1;
    }

    public function getStorageCharge()
    {
        $lastExecuted = $this->chargeable->last_executed_at;
        if ($lastExecuted && Carbon::parse($lastExecuted)->diffInHours($this->today) < 12) {
            throw new ChargeException("last_paid_at was executed in 12 hours.");
        }

        $releasedAt = $this->chargeable->released_at;
        if ($releasedAt) {
            Feishu::sendNotifyText("released_at bulk storage found. " . json_encode([$this->chargeable->id, $releasedAt]), Feishu::LEVEL_WARN, [
                Feishu::TAG_STORAGE,
            ]);
        }

        // 开始计仓储费的时间 = 开始占用储位的时间 + 免租期
        $startPaidAt = Carbon::parse($this->chargeable->held_at)->startOfHour()->addDays(WarehouseStorageHistory::FREE_DAYS);

        // 当下扣费提前收取的费用周期 = 上次扣费的周期结束日期开始，加15天，到下次扣费周期的开始日期结束
        $this->meta["nextFeeStartedAt"] = $this->lastPaidAt()->format('Y-m-d');
        $this->meta["nextFeeEndedAt"] = $this->nextPaidAt()->format('Y-m-d');

        $containerId = $this->chargeable->container_id;
        $divInHours = $this->lastPaidAt()->diffInHours($startPaidAt) % (15 * 24);

        if ($divInHours != 0) {
            // throw new ChargeException("Validate current paid % start paid != 0");
        }

        if (!$releasedAt) {
            // 判断仓库是否存在库存
            $ids = WarehouseStorageBox::where('container_id', $containerId)->pluck('id');
            $totalMountedCount = WarehouseStorageBoxCommodity::whereIn('box_id', $ids)->get()->filter(function ($item, $key) {
                return $item->mounted_count >= 0;
            })->sum("mounted_count");

            if ($totalMountedCount <= 0) {
                return null;
            }
        }

        $charge = 1 * $this->costTerm;

        $logMeta = [
            'last_executed_at' => $this->today,
            'last_paid_at' => $this->lastPaidAt(),
            'next_paid_at' => $this->nextPaidAt(),
            'start_paid_at' => $startPaidAt,
            'diff_in_hours' => $this->lastPaidAt()->diffInHours($startPaidAt),
            'div_in_hours' => $divInHours,
            'meta' => $this->meta,
            'container_id' => $containerId,
            'cost_term' => $this->costTerm,
            'originPrice' => 1,
            'charge' => $charge
        ];
        Helper::WriteLog('bulk-storage-charge-15days', json_encode($logMeta));

        $this->newMessage[] = '仓库' . $this->getWarehouseCode() . ' 大宗储位仓租扣费' . $this->chargeable->container->join_container_id . ',仓租:' . $charge;
        return new ChargeItem(static::getChargeName('CHARGE_NAME_STORAGE'), $charge, [
            'discount' => [
                'value' => $this->getStorageChargeDiscount(),
                'operator' => "*"
            ]
        ], [], $logMeta);
    }
}
