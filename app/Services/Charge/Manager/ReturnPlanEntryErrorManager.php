<?php

namespace App\Services\Charge\Manager;

use App\UserBill;
use App\ReturnPlanEntryError;
use App\Services\Charge\ChargeItem;

class ReturnPlanEntryErrorManager extends ChargeManager
{
    public function __construct(ReturnPlanEntryError $entryError)
    {
        $this->chargeable = $entryError;
    }

    public function chargeItemsAtOnce()
    {
        return collect([
            $this->getChangeBarcodeCharge(),
            $this->getDiscardCharge(),
            $this->getTakePhotoCharge(),
        ])->filter(function ($item, $key) {
            return $item && $item->base() > 0;
        })->toArray();
    }

    public function executeChargeAtOnce()
    {
        $totalPrice = $this->totalPrice();
        $barcode = $this->chargeable->barcode;
        $newBarcode = $this->chargeable->new_barcode;
        $count = $this->chargeable->count;

        $message = '';

        if (in_array(ChargeManager::CHARGE_NAME_CHANGE_BARCODE, $this->selectNames)) {
            $message .= '异常货物换标，条码：' . $barcode . ' 数量：' . $count . ' 新条码：' . $newBarcode;
        }

        if (in_array(ChargeManager::CHARGE_NAME_DISCARD, $this->selectNames)) {
            $message .= '异常货物弃置，条码：' . $barcode . ' 数量：' . $count;
        }

        if (in_array(ChargeManager::CHARGE_NAME_TAKE_PHOTO, $this->selectNames)) {
            $message .= '异常货物拍照，条码：' . $barcode;
        }

        return $this->executeAtomicCharge($totalPrice, $message);
    }

    public function chargeItemsPeriodically()
    {
        return collect([
            $this->getHandleTimeoutCharge(),
        ])->filter(function ($item, $key) {
            return $item && $item->base() > 0;
        })->toArray();
    }

    public function executeChargePeriodically()
    {
        $totalPrice = $this->totalPrice();
        $trackingNumber = $this->chargeable->tracking;
        $message = '退仓包裹' . $this->chargeable->tracking . '于' . $this->chargeable->created_at . '上架，其中的' .
            $this->chargeable->barcode . '为不可识别条码，由于未能及时处理，延迟处理费为' . $totalPrice;

        return $this->executeAtomicCharge($totalPrice, $message, null, $trackingNumber, null, true);
    }

    public function createUserBillPeriodically()
    {
        $totalPrice = $this->totalPrice();
        $message = '退仓包裹' . $this->chargeable->tracking . '于' . $this->chargeable->created_at . '上架，其中的' .
            $this->chargeable->barcode . '为不可识别条码，由于未能及时处理，延迟处理费为' . $totalPrice;

        UserBill::create([
            'user_id' => $this->chargeable->user_id,
            'order_id' => 0,
            'remark' => $message,
            'amount' =>  $totalPrice
        ]);
    }

    public function getChangeBarcodeCharge()
    {
        $charge = 0.6 * $this->chargeable->count;
        return new ChargeItem(static::CHARGE_NAME_CHANGE_BARCODE, $charge);
    }

    public function getDiscardCharge()
    {
        $charge = 0.1 * $this->chargeable->count;
        return new ChargeItem(static::CHARGE_NAME_DISCARD, $charge);
    }

    public function getTakePhotoCharge()
    {
        if (empty($this->chargeable->images)) {
            return null;
        }
        $charge = 1 * count($this->chargeable->images);
        return new ChargeItem(static::CHARGE_NAME_TAKE_PHOTO, $charge);
    }

    public function getHandleTimeoutCharge()
    {
        $charge = 0.5;

        if (!isset($this->chargeable->entryBox->entry)) {
            return null;
        }

        if ($this->chargeable->entryBox->entry->is_truck) {
            $charge = 3;
        }

        return new ChargeItem(static::CHARGE_NAME_HANDLE_TIMEOUT, $charge);
    }
}
