<?php

namespace App\Services\Charge\Manager;

use App\Helper;
use App\OutboundOrder;
use App\Services\Charge\ChargeItem;
use App\Warehouse;

class ReturnOrderClaimManager extends ChargeManager
{
    public function __construct(OutboundOrder $shippingOrder)
    {
        $this->chargeable = $shippingOrder;
    }

    public function chargeItemsAtOnce()
    {
        return collect([
            $this->getHandleCharge(),
        ])->filter(function ($item, $key) {
            return $item && $item->base() > 0;
        })->toArray();
    }

    public function executeChargeAtOnce($force = false)
    {
        $meta = $this->priceTable();
        $totalPrice = $this->totalPrice();
        $orderId = $this->chargeable->orderId;
        $trackingNumber = $this->chargeable->tracking_no;
        $message = '出库单' .  $orderId . '认领退件';

        return $this->executeAtomicCharge($totalPrice, $message, $orderId, $trackingNumber, $meta, $force);
    }

    public function getHandleCharge()
    {
        // @TODO 加币费用未确认
        $chargeMoney = 0.5 * $this->chargeable->transferCount;
        $charge = Helper::getCurrencyData([
            Warehouse::CURRENCY_USD => $chargeMoney,
            Warehouse::CURRENCY_CAD => 0,
        ], $this->chargeable->currency);
        // 记录下如果有加币的用户走到这里，有个记录
        if ($this->chargeable->currency == Warehouse::CURRENCY_CAD) {
            Helper::writeLog('cad-system-not-set-money', 'model:' . ReturnOrderClaimManager::class . '；id：' . $this->chargeable->id);
        }
        return new ChargeItem(static::getChargeName('CHARGE_NAME_HANDLE'), $charge);
    }
}
