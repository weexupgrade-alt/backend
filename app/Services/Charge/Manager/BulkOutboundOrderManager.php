<?php

namespace App\Services\Charge\Manager;

use App\UserBill;
use App\Services\Charge\ChargeItem;
use App\BulkOutboundOrder;
use App\BulkOutboundOrderDelivery;
use App\MessageHelper;
use App\Services\UserPanelService;
use Carbon\Carbon;

class BulkOutboundOrderManager extends ChargeManager
{
    private $subDays;

    public function __construct(BulkOutboundOrder $bulkOrder)
    {
        $this->chargeable = $bulkOrder;
        $this->subDays = Carbon::now()->diffInDays($this->chargeable->updated_at);
    }

    public function chargeItemsPeriodically()
    {
        return collect([
            $this->getLatePaymentCharge(),
        ])->filter(function ($item, $key) {
            return $item && $item->base() > 0;
        })->toArray();
    }

    public function executeChargePeriodically()
    {
        $totalPrice = $this->totalPrice();
        $message = '您的大宗订单：' . $this->chargeable->orderId . '因余额不足未能发货，逾期' . $this->subDays . '天, 收取滞纳金：' . $totalPrice;
        return $this->executeAtomicCharge($totalPrice, $message);
    }

    public function createUserBillPeriodically()
    {
        $totalPrice = $this->totalPrice();
        $userId = $this->chargeable->user_id;
        $orderId = $this->chargeable->orderId;
        $message = '您的大宗订单：' . $this->chargeable->orderId . '因余额不足未能发货，逾期' . $this->subDays . '天, 收取滞纳金：' . $totalPrice;

        UserBill::create([
            'user_id' => $this->chargeable->user_id,
            'order_id' => $this->chargeable->id,
            'remark' => $message,
            'amount' =>  $totalPrice
        ]);
        MessageHelper::createBulkOutboundOrderWaitShippedMessage($userId, $orderId, $totalPrice, $this->subDays);
    }

    public function executeChargeAtOnce()
    {
        $meta = $this->priceTable();
        $totalPrice = $this->totalPrice();
        $orderId = $this->chargeable->orderId;
        $message = '大宗订单' . $orderId . '扣费';

        return $this->executeAtomicCharge($totalPrice, $message, $orderId, $meta);
    }

    protected function getTrayCount()
    {
        return $this->chargeable->meta['tray_count'] ?? 0;
    }

    // 大宗运费折扣
    public function getShippingChargeDiscount()
    {
        $chargeable = $this->chargeable;
        return $chargeable->user->getDiscount(
            $chargeable->warehouse_id,
            UserPanelService::NAME_SHIPPING,
            UserPanelService::TYPE_BULK_COMMODITY,
            UserPanelService::MODE_BY_VENDOR,
            $chargeable->getShippingChannelKey()
        );
    }

    // 大宗处理费折扣
    public function getProcessingChargeDiscount()
    {
        $chargeable = $this->chargeable;
        return $chargeable->user->getDiscount(
            $chargeable->warehouse_id,
            UserPanelService::NAME_HANDLE,
            UserPanelService::TYPE_BULK_COMMODITY,
            UserPanelService::MODE_DEFAULT
        );
    }

    // 大宗包材费折扣
    public function getPackageChargeDiscount()
    {
        $chargeable = $this->chargeable;
        return $chargeable->user->getDiscount(
            $chargeable->warehouse_id,
            UserPanelService::NAME_PACKING,
            UserPanelService::TYPE_BULK_COMMODITY,
            UserPanelService::MODE_DEFAULT
        );
    }

    // 大宗自提费折扣
    public function getPickupSelfChargeDiscount()
    {
        $chargeable = $this->chargeable;
        return $chargeable->user->getDiscount(
            $chargeable->warehouse_id,
            UserPanelService::NAME_PICKUP_SELF,
            UserPanelService::TYPE_BULK_COMMODITY,
            UserPanelService::MODE_DEFAULT
        );
    }

    // 大宗换标费折扣
    public function getChangeBarcodeChargeDiscount()
    {
        $chargeable = $this->chargeable;
        return $chargeable->user->getDiscount(
            $chargeable->warehouse_id,
            UserPanelService::NAME_CHANGE_BARCODE,
            UserPanelService::TYPE_BULK_COMMODITY,
            UserPanelService::MODE_DEFAULT
        );
    }

    public function getPackingCharge()
    {
        $charge = 0;

        foreach ($this->chargeable->deliveryBoxes() as $box) {
            if ($box->packingMaterial) {
                $charge += $box->packingMaterial->charge;
            }
        }

        //卡板（托盘）的包材费
        $perTrayCharge = 15;
        $charge += $perTrayCharge * $this->getTrayCount();

        return new ChargeItem(static::CHARGE_NAME_PACKING, $charge, [
            'discount' => [
                'value' => $this->getPackageChargeDiscount(),
                'operator' => "*"
            ]
        ]);
    }

    public function getShippingCharge()
    {
        $charge = 0;
        $id = $this->chargeable->id;

        // 防止递归调用 重新查询Order包含的Delivery
        $deliveries = BulkOutboundOrderDelivery::where("order_id", $id)->get();
        foreach ($deliveries as $delivery) {
            foreach ($delivery->boxes as $box) {
                $charge += $box->base_shipping_charge;
            }
        }

        return new ChargeItem(static::CHARGE_NAME_SHIPPING, $charge, [
            'discount' => [
                'value' => $this->getShippingChargeDiscount(),
                'operator' => "*"
            ]
        ]);
    }

    public function getShippingAdditionalCharge()
    {
        $charge = 0;
        $id = $this->chargeable->id;

        // 防止递归调用 重新查询Order包含的Delivery
        $deliveries = BulkOutboundOrderDelivery::where("order_id", $id)->get();
        foreach ($deliveries as $delivery) {
            foreach ($delivery->boxes as $box) {
                $charge += $box->base_shipping_additional_charge;
            }
        }

        return new ChargeItem(static::CHARGE_NAME_SHIPPING_ADDITIONAL, $charge);
    }

    public function getChangeBarcodeCharge()
    {
        $charge = 0;
        $perTagCharge = 0.3;

        foreach ($this->chargeable->deliveries as $delivery) {
            foreach ($delivery->items as $item) {
                if ($item->new_barcode) {
                    $charge += $perTagCharge * $item->count;
                }
            }
        }

        return new ChargeItem(static::CHARGE_NAME_CHANGE_BARCODE, $charge, [
            'discount' => [
                'value' => $this->getChangeBarcodeChargeDiscount(),
                'operator' => "*"
            ]
        ]);
    }

    public function getCategoryCharge()
    {
        $charge = 0;
        // 品类数小于gateCount不计费
        $gateCount = 2;

        foreach ($this->chargeable->deliveryBoxes() as $box) {
            if ($box->items->count() <= $gateCount) {
                continue;
            }

            $charge += 1 * $box->items->count();
        }

        return new ChargeItem(static::CHARGE_NAME_CATEGORY, $charge);
    }

    public function getLatePaymentCharge()
    {
        // 获取一次性收费名目的总额
        $currentTerm = $this->chargeTerm;
        $this->setChargeTerm(static::CHARGE_TERM_AT_ONCE);
        $amount = $this->totalPrice();
        $this->setChargeTerm($currentTerm);

        // 有足够余额付大宗出库费用则不扣滞纳金
        if ($this->chargeable->user->hasEnoughAmount($amount)) {
            return null;
        }

        if ($this->subDays <= 5) {
            return null;
        }

        $totalPrice  = $amount * 0.01;

        return new ChargeItem(static::CHARGE_NAME_LATE_PAYMENT, $totalPrice);
    }
}
