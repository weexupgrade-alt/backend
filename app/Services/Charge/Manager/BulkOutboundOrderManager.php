<?php

namespace App\Services\Charge\Manager;

use App\Services\Charge\ChargeItem;
use App\BulkOutboundOrder;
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
                'value' => $this->chargeable->getPackageChargeDiscount(),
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
                'value' => $this->chargeable->getShippingChargeDiscount(),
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
                'value' => $this->chargeable->getChangeBarcodeChargeDiscount(),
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
