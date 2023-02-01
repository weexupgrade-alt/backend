<?php

namespace App\Services\Charge\Manager;

use App\Exceptions\LogicException;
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

    public function getChangeBarcodeCharge()
    {
        $charge = 0;
        $perTagCharge = 0.2;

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


    /**
     * 统计该订单下，所有box的超长附加费
     */
    public function getOverLongPrice(){
        $charge = $this->sumExtraPrice(static::CHARGE_NAME_OVER_LONG);
        return new ChargeItem(static::CHARGE_NAME_OVER_LONG, $charge);
    }

    /**
     * @return ChargeItem
     * 统计该订单下 超重附加费
     */
    public function getOverWeightPrice(){
        $charge = $this->sumExtraPrice(static::CHARGE_NAME_OVER_WEIGHT);
        return new ChargeItem(static::CHARGE_NAME_OVER_WEIGHT, $charge);
    }

    /**
     * @return ChargeItem
     * 统计该订单下 超大件附加费
     */
    public function getOverLargePrice(){
        $charge = $this->sumExtraPrice(static::CHARGE_NAME_OVER_LARGE);
        return new ChargeItem(static::CHARGE_NAME_OVER_LARGE, $charge);
    }

    /**
     * 偏远附加费
     */
    public function getRemotePrice(){
        $charge = $this->sumExtraPrice(static::CHARGE_NAME_ADDRESS_REMOTE);
        return new ChargeItem(static::CHARGE_NAME_ADDRESS_REMOTE, $charge);
    }

    /**
     * 统计订单box下的几个附加费
     */
    private function sumExtraPrice($name){
        $charge = 0;
        foreach ($this->chargeable->deliveries as $delivery) {
            foreach ($delivery->boxes as $box) {
                if (empty($box->extra_price_table)){
                    continue;
                }
                foreach ($box->extra_price_table as $item){
                    if ($item['name'] == $name){
                        $charge += $item['price'];
                    }
                }
            }
        }
        return $charge;
    }
}
