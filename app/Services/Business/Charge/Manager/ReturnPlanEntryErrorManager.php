<?php

namespace App\Services\Business\Charge\Manager;

use App\Helper;
use App\Jobs\Charge\CompareChargeJob;
use App\ReturnPlanEntryError;
use App\Services\Business\Charge\ChargeItem;
use App\Services\Internal\UserPanel\UserPanelService;
use App\Warehouse;

class ReturnPlanEntryErrorManager extends ChargeManager
{
    public const PACKAGE_NAME_ERROR_ITEMS = 'error_items';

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

    public function chargeItemsAtOnceUserPanel()
    {
        $service = app('user_panel');

        // 计费需要计算的额外参数
        $extraParam = [
            'changes_count' => $this->chargeable->count,
            'discards_count' => $this->chargeable->count,
            'photos_count' => empty($this->chargeable->images) ? 0 : count($this->chargeable->images),
            'chargeable_id' => (string)$this->chargeable->id,
            'chargeable_class' => get_class($this->chargeable),
        ];
        return $service->getChargePackages(
            self::PACKAGE_NAME_ERROR_ITEMS,
            UserPanelService::PACKAGE_TYPE_RETURN_PLAN,
            UserPanelService::CHARGE_TYPE_AT_ONCE,
            $this->chargeable->currency,
            $this->chargeable->user_id,
            $this->chargeable->warehouse_id,
            $extraParam
        );
    }
    public function doChargeSuccess()
    {
        CompareChargeJob::dispatch($this->chargeable, $this->totalPrice())->onQueue('compare-charge');
    }

    public function executeChargeAtOnce($force = false)
    {
        $totalPrice = $this->totalPrice();
        $barcode = $this->chargeable->barcode;
        $newBarcode = $this->chargeable->new_barcode;
        $count = $this->chargeable->count;

        $message = '';
        $engMessage = '';

        if (in_array(ChargeManager::getChargeName('CHARGE_NAME_CHANGE_BARCODE'), $this->selectNames)) {
            // @codingStandardsIgnoreLine
            $message .= '异常货物换标，条码：' . $barcode . ' 数量：' . $count . ' 新条码：' . $newBarcode;
            $engMessage .= 'Relabel Irregular Goods | Barcode: ' . $barcode . ' | Qty: ' . $count . ' | New Barcode: ' ;
        }

        if (in_array(ChargeManager::getChargeName('CHARGE_NAME_DISCARD'), $this->selectNames)) {
            // @codingStandardsIgnoreLine
            $message .= '异常货物弃置，条码：' . $barcode . ' 数量：' . $count;
            $engMessage .= 'Disposal of Irregular Goods | Barcode: ' . $barcode . ' | Qty: ' . $count ;
        }

        if (in_array(ChargeManager::getChargeName('CHARGE_NAME_TAKE_PHOTO'), $this->selectNames)) {
            // @codingStandardsIgnoreLine
            $message .= '异常货物拍照，条码：' . $barcode;
            $engMessage .= 'Photo Documentation of Irregular Goods | Barcode: ' . $barcode ;
        }

        $meta['eng_message'] = $engMessage;
        return $this->executeAtomicCharge($totalPrice, $message, null, null, $meta, $force);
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
        // @codingStandardsIgnoreStart
        $message = '退仓包裹' . $this->chargeable->tracking . '于' . $this->chargeable->created_at . '上架，其中的' .
            $this->chargeable->barcode . '为不可识别条码，由于未能及时处理，延迟处理费为' . $totalPrice;
        // @codingStandardsIgnoreEnd

        return $this->executeAtomicCharge($totalPrice, $message, null, $trackingNumber, null, true);
    }

    public function getChangeBarcodeCharge()
    {
        // @TODO 加币费用未确认
        $chargeMoney = 0.6 * $this->chargeable->count;
        $charge = Helper::getCurrencyData([
            Warehouse::CURRENCY_USD => $chargeMoney,
            Warehouse::CURRENCY_CAD => 0,
        ], $this->chargeable->currency);
        // 记录下如果有加币的用户走到这里，有个记录
        if ($this->chargeable->currency == Warehouse::CURRENCY_CAD) {
            Helper::writeLog('cad-system-not-set-money', 'model:' . ReturnPlanEntryError::class . '；id：' . $this->chargeable->id);
        }
        return new ChargeItem(static::getChargeName('CHARGE_NAME_CHANGE_BARCODE'), $charge);
    }

    public function getDiscardCharge()
    {
        // @TODO 加币费用未确认
        $chargeMoney = 0.1 * $this->chargeable->count;
        $charge = Helper::getCurrencyData([
           Warehouse::CURRENCY_USD => $chargeMoney,
           Warehouse::CURRENCY_CAD => 0,
        ], $this->chargeable->currency);
        // 记录下如果有加币的用户走到这里，有个记录
        if ($this->chargeable->currency == Warehouse::CURRENCY_CAD) {
            Helper::writeLog('cad-system-not-set-money', 'model:' . ReturnPlanEntryError::class . '；id：' . $this->chargeable->id);
        }
        return new ChargeItem(static::getChargeName('CHARGE_NAME_DISCARD'), $charge);
    }

    public function getTakePhotoCharge()
    {
        if (empty($this->chargeable->images)) {
            return null;
        }
        // @TODO 加币费用未确认
        $chargeMoney = 1 * count($this->chargeable->images);
        $charge = Helper::getCurrencyData([
            Warehouse::CURRENCY_USD => $chargeMoney,
            Warehouse::CURRENCY_CAD => 0,
        ], $this->chargeable->currency);
        // 记录下如果有加币的用户走到这里，有个记录
        if ($this->chargeable->currency == Warehouse::CURRENCY_CAD) {
            Helper::writeLog('cad-system-not-set-money', 'model:' . ReturnPlanEntryError::class . '；id：' . $this->chargeable->id);
        }
        return new ChargeItem(static::getChargeName('CHARGE_NAME_TAKE_PHOTO'), $charge);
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

        $chargeMoney = $charge;
        $charge = Helper::getCurrencyData([
            Warehouse::CURRENCY_USD => $chargeMoney,
            Warehouse::CURRENCY_CAD => 0,
        ], $this->chargeable->currency);
        // 记录下如果有加币的用户走到这里，有个记录
        if ($this->chargeable->currency == Warehouse::CURRENCY_CAD) {
            Helper::writeLog('cad-system-not-set-money', 'model:' . ReturnPlanEntryError::class . '；id：' . $this->chargeable->id);
        }
        return new ChargeItem(static::getChargeName('CHARGE_NAME_HANDLE_TIMEOUT'), $charge);
    }
}
