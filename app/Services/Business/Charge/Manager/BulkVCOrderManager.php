<?php

namespace App\Services\Business\Charge\Manager;

use App\Exceptions\LogicException;
use App\Helper;
use App\Services\Business\Charge\ChargeItem;

/**
 * @deprecated
 */
class BulkVCOrderManager extends BulkOutboundOrderManager
{
    public function chargeItemsAtOnce()
    {
        Helper::deprecatedLog("BulkVCOrderManager");
        throw new LogicException("VC order is not supported yet");
//        return collect([
//            $this->getHandleCharge(),
//            $this->getPackingCharge(),
//            $this->getChangeBarcodeCharge(),
//            $this->getCategoryCharge(),
//        ])->filter(function ($item, $key) {
//            return $item && $item->base() > 0;
//        })->toArray();
    }

    public function getHandleCharge()
    {
        $deliveriesCount = 1;
        $charge = 100;
        $perCharge = 10;

        // 由于 delivery 不可能 > 10 ， 所以下面的代码注释掉
        //        if ($deliveriesCount > 10) {
        //            $charge += ($deliveriesCount - 10) * $perCharge;
        //        }

        //卡板（托盘）的处理费
        $perTrayCharge = 5;
        $charge += $perTrayCharge * $this->getTrayCount();

        return new ChargeItem(static::getChargeName('CHARGE_NAME_HANDLE'), $charge, [
            'discount' => [
                'value' => $this->chargeable->getProcessingChargeDiscount(),
                'operator' => "*"
            ]
        ]);
    }
}
