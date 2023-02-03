<?php

namespace App\Services\Charge\Manager;

use App\BulkOutboundOrderDeliveryBoxShippingAdapter;
use App\Exceptions\LogicException;
use App\Services\Charge\ChargeItem;
use App\BulkOutboundOrder;
use Carbon\Carbon;

class BulkOutboundOrderManager extends ChargeManager
{
    private $subDays;

    private $extraPriceByBoxId = [];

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
     * @param $box
     * @param $channel
     * @return array
     * 获取某个 box 的附加费
     * 先判断是否曾获取过附加费，避免反复获取
     */
    private function getExtraPriceByBox($box,$channel){
        if (isset($this->extraPriceByBoxId[$box['id']])){
            return $this->extraPriceByBoxId[$box['id']];
        }
        $order = new BulkOutboundOrderDeliveryBoxShippingAdapter($box, $channel);
        $extraData = $channel->getExtraPrice($order,true);

        $this->extraPriceByBoxId[$box['id']] = $extraData;
        return $extraData;
    }


    /**
     * 统计该订单下，的超长附加费
     */
    public function getOverLongPrice(){
        $charge = 0;
        foreach ($this->chargeable->deliveries as $delivery) {
            $channel = $delivery->getShippingChannel();
            if (!$channel) {
                continue;
            }
            foreach ($delivery->boxes as $box) {
                $extraData = $this->getExtraPriceByBox($box,$channel);
                $charge += $extraData['over_long_price'];
            }
        }
        return new ChargeItem(static::CHARGE_NAME_OVER_LONG, $charge);
    }

    /**
     * @return ChargeItem
     * 统计该订单下 超重附加费
     */
    public function getOverWeightPrice(){
        $charge = 0;
        foreach ($this->chargeable->deliveries as $delivery) {
            $channel = $delivery->getShippingChannel();
            if (!$channel) {
                continue;
            }
            foreach ($delivery->boxes as $box) {
                $extraData = $this->getExtraPriceByBox($box,$channel);
                $charge += $extraData['over_weight_price'];
            }
        }
        return new ChargeItem(static::CHARGE_NAME_OVER_WEIGHT, $charge);
    }

    /**
     * @return ChargeItem
     * 统计该订单下 超大件附加费
     */
    public function getOverLargePrice(){
        $charge = 0;
        foreach ($this->chargeable->deliveries as $delivery) {
            $channel = $delivery->getShippingChannel();
            if (!$channel) {
                continue;
            }
            foreach ($delivery->boxes as $box) {
                $extraData = $this->getExtraPriceByBox($box,$channel);
                $charge += $extraData['over_large_price'];
            }
        }
        return new ChargeItem(static::CHARGE_NAME_OVER_LARGE, $charge);
    }

    /**
     * 偏远附加费
     */
    public function getRemotePrice(){
        $charge = 0;
        foreach ($this->chargeable->deliveries as $delivery) {
            $channel = $delivery->getShippingChannel();
            if (!$channel) {
                continue;
            }
            foreach ($delivery->boxes as $box) {
                $order = new BulkOutboundOrderDeliveryBoxShippingAdapter($box, $channel);
                $address = $order->shipToAddress();
                if (!$address) {
                    throw new LogicException('Cant find order address...', 100);
                }
                // 获得该box的偏远地址附加费
                $charge += $channel->getRemoteExtraPrice($address->postal_code);
            }
        }
        return new ChargeItem(static::CHARGE_NAME_ADDRESS_REMOTE, $charge);
    }

    public function getBusySeasonCharge()
    {
        $charge = 0;
        foreach ($this->chargeable->deliveries as $delivery) {
            $channel = $delivery->getShippingChannel();
            if (!$channel) {
                continue;
            }
            foreach ($delivery->boxes as $box) {
                $extraData = $this->getExtraPriceByBox($box,$channel);
                if ($extraData['over_large_price'] > 0){
                    $charge += static::$busySeasonPrice['large'];
                }elseif ($extraData['over_long_price'] > 0 || $extraData['over_weight_price']){
                    $charge += static::$busySeasonPrice['long_weight'];
                }else{
                    $charge += 0;
                }
            }
        }
        return new ChargeItem(static::CHARGE_NAME_BUSY_SEASON, $charge);
    }
}
