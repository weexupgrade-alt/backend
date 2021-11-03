<?php

namespace App\Services\Charge\Manager;

use App\UserBill;
use App\Services\Charge\ChargeItem;
use App\BulkOutboundOrder;
use App\BulkOutboundOrderDelivery;
use App\MessageHelper;
use App\Services\UserPanel\UserPanelService;
use Carbon\Carbon;

class BulkOutboundOrderManager extends ChargeManager
{
    private $subDays;

    public function __construct(BulkOutboundOrder $bulkOrder)
    {
        $this->chargeable = $bulkOrder;
        $this->subDays = Carbon::now()->diffInDays($this->chargeable->updated_at);
    }

    public function executeChargeAtOnce()
    {
        $meta = $this->priceTable();
        $totalPrice = $this->totalPrice();
        $orderId = $this->chargeable->orderId;
        // $trackingNumber = $this->chargeable->trackings();
        $trackingNumber = null;
        $message = '大宗订单' . $orderId . '扣费';

        return $this->executeAtomicCharge($totalPrice, $message, $orderId, $trackingNumber, $meta);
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

    public function doChargeSuccess()
    {
        // $service = app('user_panel');
        // $commodities = $this->chargeable->items();
        // foreach($commodities as $commodity) {
        //     $service->writeProductLog(
        //         $this->getChargeOwner(),
        //         $this->chargeable->warehouse_id,
        //         $commodity->id,
        //         get_class($commodity),
        //         "outbound"
        //     );
        // }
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

        foreach ($this->chargeable->deliveries as $delivery) {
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

        foreach ($this->chargeable->deliveries as $delivery) {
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
}
