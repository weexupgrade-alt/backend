<?php

namespace App\Services\Charge\Manager;

use App\Helper;
use App\RangeMatcher;
use App\Services\Charge\ChargeItem;
use App\Warehouse;
use App\WarehousesStorageCommodity;
use Carbon\Carbon;
use LogicException;

class CommodityStorageManager extends ChargeManager
{
    private $isBusy = true;

    // 执行扣费的周期(天)
    private $costTerm;

    public function __construct(WarehousesStorageCommodity $currentStorage)
    {
        $this->chargeable = $currentStorage;

    }

    private function lastPaidAt()
    {
        return Carbon::parse($this->chargeable->next_paid_at)->startOfHour();
    }

    private function nextPaidAt()
    {
        return $this->lastPaidAt()->addDays($this->costTerm);
    }

    private function refreshPaidAt()
    {
        // $lastExecuted = $this->chargeable->last_executed_at;
        // if ($lastExecuted && Carbon::parse($lastExecuted)->diffInHours($this->today) < 12) {
        //     Feishu::sendNotifyText("last_paid_at was executed in 12 hours. " . json_encode([$this->chargeable->id, $lastExecuted]));
        // }

        // $this->chargeable->last_executed_at = $this->today;
        // $this->chargeable->last_paid_at = $this->lastPaidAt();
        // $this->chargeable->next_paid_at = $this->nextPaidAt();
        // $this->chargeable->save();
    }

    private function getWarehouseCode()
    {
        $warehouse = Warehouse::find($this->chargeable->warehouse_id);
        return $warehouse->code;
    }

    public function chargeItemsPeriodically()
    {
        return collect([
            $this->getStorageCharge(),
            $this->extraCharge(),
        ])->filter(function ($item, $key) {
            return $item && $item->base() > 0;
        })->toArray();
    }

    public function executeChargePeriodically()
    {
        $totalPrice = $this->totalPrice();

        $message = '仓库' . $this->getWarehouseCode() . ' 小包仓租扣费' . $this->chargeable->container->container_id;

        return $this->executeAtomicCharge($totalPrice, $message, null, null, null, true);
    }

    public function doChargeSuccess()
    {
        $this->refreshPaidAt();
    }

    public function getStorageCharge()
    {
        $commodity = $this->chargeable->container->commodity;
        //获取货物类型
        $commodityType = $commodity->getCommodityType();
        //小包库龄
        $putOndays = $this->chargeable->putOnDays();

        //价格表配置文件
        $priceTableFilePath = config_path() . '/storage/price_table/commodity.csv';
        $priceTable = Helper::readCsv($priceTableFilePath);
        $charge = null;
        $volume = $commodity->volume('m');

        foreach ($priceTable as $record) {
            $dayRange = $record['days'];

            $mather = new RangeMatcher($dayRange);

            if ($mather->matching($putOndays)) {

                try {
                    $commodityType = trim(strtolower($commodityType));
                    $originPrice = $record[$commodityType] ?? $record[$commodityType];
                } catch (\ErrorException $e) {
                    throw new LogicException('Cant find price of commodity type ' . $commodityType);
                }

                $charge = round($originPrice, 2) * $volume * $this->chargeable->count;
            }
        }

        return new ChargeItem(static::CHARGE_NAME_STORAGE, $charge, [
            'discount' => [
                'value' => $this->chargeable->getStorageChargeDiscount(),
                'operator' => "*"
            ],
            'calc_process' => [
                'commodity_type' => $commodityType,
                'putOnDays' => $putOndays,
                'weight' => $commodity->weight,
                'length' => $commodity->length,
                'width' => $commodity->width,
                'height' => $commodity->height,
                'count' => $this->chargeable->count,
                'volume' => $volume,
            ]
        ]);
    }


    /**
     * 旺季附加费
     *
     * @return void
     */
    public function extraCharge() {
        $volume = $this->chargeable->container->commodity->volume('m');

        $charge = $this->isBusy == true ? ceil(0.1 * $volume * $this->chargeable->count) : 0;

        return new ChargeItem(static::CHARGE_NAME_STORAGE_BUSY_SEASON_ADDITIONAL, $charge, [
            'discount' => [
                'value' => $this->chargeable->getStorageChargeDiscount(),
                'operator' => "*"
            ],
        ]);
    }
}
