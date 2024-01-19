<?php

namespace App\Services\Charge\Manager;

use App\BulkOutboundOrderDeliveryBoxShippingAdapter;
use App\Exceptions\LogicException;
use App\Helper;
use App\Services\Charge\ChargeItem;
use App\BulkOutboundOrder;
use App\Services\Charge\ChargeItemWithReduce;
use App\Warehouse;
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

    public function executeChargeAtOnce($force = false)
    {
        $meta = $this->priceTable();
        $totalPrice = $this->totalPrice();
        $orderId = $this->chargeable->orderId;
        // $trackingNumber = $this->chargeable->trackings();
        $trackingNumber = null;
        $message = '大宗订单' . $orderId . '扣费';

        return $this->executeAtomicCharge($totalPrice, $message, $orderId, $trackingNumber, $meta, $force);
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
        $perTrayCharge = Helper::getCurrencyData([
            Warehouse::CURRENCY_USD => 15,
            Warehouse::CURRENCY_CAD => 20
        ], $this->chargeable->currency);

        $charge += $perTrayCharge * $this->getTrayCount();

        return new ChargeItem(static::getChargeName('CHARGE_NAME_PACKING'), $charge, [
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

        return new ChargeItem(static::getChargeName('CHARGE_NAME_SHIPPING'), $charge, [
            'discount' => [
                'value' => $this->chargeable->getShippingChargeDiscount(),
                'operator' => "*"
            ]
        ]);
    }

    public function getChangeBarcodeCharge()
    {
        $charge = 0;
        $perTagCharge = Helper::getCurrencyData([
            Warehouse::CURRENCY_USD => 0.2,
            Warehouse::CURRENCY_CAD => 0.4,
        ], $this->chargeable->currency);

        foreach ($this->chargeable->deliveries as $delivery) {
            foreach ($delivery->items as $item) {
                if ($item->newBarcodes) {
                    foreach ($item->newBarcodes as $newBarcode) {
                        $charge += $perTagCharge * $newBarcode->count;
                    }
                }
            }
        }

        return new ChargeItem(static::getChargeName('CHARGE_NAME_CHANGE_BARCODE'), $charge, [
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

            $chargeMoney = Helper::getCurrencyData([
                Warehouse::CURRENCY_USD => 1,
                Warehouse::CURRENCY_CAD => 1.5
            ], $this->chargeable->currency);
            $charge += $chargeMoney * $box->items->count();
        }

        return new ChargeItem(static::getChargeName('CHARGE_NAME_CATEGORY'), $charge);
    }

    /**
     * @param $box
     * @param $channel
     * @return array
     * 获取某个 box 的附加费
     * 先判断是否曾获取过附加费，避免反复获取
     */
    private function getExtraPriceByBox($box, $channel)
    {
        if (isset($this->extraPriceByBoxId[$box['id']])) {
            return $this->extraPriceByBoxId[$box['id']];
        }
        $order = new BulkOutboundOrderDeliveryBoxShippingAdapter($box, $channel);
        $extraData = $channel->getExtraPrice($order, true);

        $this->extraPriceByBoxId[$box['id']] = $extraData;
        return $extraData;
    }


    /**
     * @return ChargeItemWithReduce|null
     * @throws LogicException
     */
    public function getOverLongPrice()
    {
        if ($this->chargeable->custom_channel) { //自提不收取
            return null;
        }
        $chargeItem = new ChargeItemWithReduce(static::getChargeName('CHARGE_NAME_OVER_LONG'), 0);
        foreach ($this->chargeable->deliveries as $delivery) {
            $channel = $delivery->getShippingChannel();
            if (!$channel) {
                continue;
            }
            foreach ($delivery->boxes as $box) {
                $extraData = $this->getExtraPriceByBox($box, $channel);
                $boxChargeItem = new ChargeItem(
                    static::getChargeName('CHARGE_NAME_OVER_LONG'),
                    $extraData['over_long_price']
                );
                $chargeItem->appendSub($boxChargeItem);
            }
        }
        return $chargeItem;
    }

    /**
     * @return ChargeItemWithReduce|null
     * @throws LogicException
     */
    public function getOverWeightPrice()
    {
        if ($this->chargeable->custom_channel) { //自提不收取
            return null;
        }
        $chargeItem = new ChargeItemWithReduce(static::getChargeName('CHARGE_NAME_OVER_WEIGHT'), 0);
        foreach ($this->chargeable->deliveries as $delivery) {
            $channel = $delivery->getShippingChannel();
            if (!$channel) {
                continue;
            }
            foreach ($delivery->boxes as $box) {
                $extraData = $this->getExtraPriceByBox($box, $channel);
                $boxChargeItem = new ChargeItem(
                    static::getChargeName('CHARGE_NAME_OVER_WEIGHT'),
                    $extraData['over_weight_price']
                );
                $chargeItem->appendSub($boxChargeItem);
            }
        }
        return $chargeItem;
    }

    /**
     * @return ChargeItemWithReduce|null
     * @throws LogicException
     */
    public function getOverLargePrice()
    {
        if ($this->chargeable->custom_channel) { //自提不收取
            return null;
        }
        $chargeItem = new ChargeItemWithReduce(static::getChargeName('CHARGE_NAME_OVER_LARGE'), 0);
        foreach ($this->chargeable->deliveries as $delivery) {
            $channel = $delivery->getShippingChannel();
            if (!$channel) {
                continue;
            }
            foreach ($delivery->boxes as $box) {
                $extraData = $this->getExtraPriceByBox($box, $channel);
                $boxChargeItem = new ChargeItem(
                    static::getChargeName('CHARGE_NAME_OVER_LARGE'),
                    $extraData['over_large_price']
                );
                $chargeItem->appendSub($boxChargeItem);
            }
        }
        return $chargeItem;
    }

    /**
     * @return ChargeItemWithReduce|null
     * @throws LogicException
     * 偏远地址附加费
     */
    public function getRemotePrice()
    {
        if ($this->chargeable->custom_channel) { //自提不收取
            return null;
        }
        $chargeItem = new ChargeItemWithReduce(static::getChargeName('CHARGE_NAME_ADDRESS_REMOTE'), 0);
        foreach ($this->chargeable->deliveries as $delivery) {
            $channel = $delivery->getShippingChannel();
            if (!$channel) {
                continue;
            }
            foreach ($delivery->boxes as $box) {
                $order = new BulkOutboundOrderDeliveryBoxShippingAdapter($box, $channel);
                // 获得该 box 的偏远地址附加费
                $charge = $channel->getRemoteExtraPrice($order);
                $boxChargeItem = new ChargeItem(
                    static::getChargeName('CHARGE_NAME_ADDRESS_REMOTE'),
                    $charge
                );
                $chargeItem->appendSub($boxChargeItem);
            }
        }
        return $chargeItem;
    }

    /**
     * @return ChargeItemWithReduce|null
     * @throws LogicException
     * 旺季附加费
     */
    public function getBusySeasonCharge()
    {
        if ($this->chargeable->custom_channel) { //自提不收取
            return null;
        }
        if (!$this->isBusySeason()) {
            return null;
        }
        $overLongPrice = $this->getOverLongPrice();
        $overWeightPrice = $this->getOverWeightPrice();
        $overLargePrice = $this->getOverLargePrice();


        $busyChargeItem = new ChargeItemWithReduce(static::getChargeName('CHARGE_NAME_BUSY_SEASON'), 0);

        // 遍历每个 box，判断是否超长超重
        $longWeightBox = array_merge($overLongPrice->getSubItem(), $overWeightPrice->getSubItem());
        foreach ($longWeightBox as $sub) {
            if ($sub->price() > 0) {
                $money = $this->getBusySeasonPrice('long_weight');
                $charge = Helper::getCurrencyData([
                    Warehouse::CURRENCY_USD => $money,
                    Warehouse::CURRENCY_CAD => 0,
                ], $this->chargeable->currency);

                $boxChargeItem = new ChargeItem(
                    static::getChargeName('CHARGE_NAME_BUSY_SEASON'),
                    $charge
                );
                $busyChargeItem->appendSub($boxChargeItem);
            }
        }

        // 判断每个箱子是否超大件
        foreach ($overLargePrice->getSubItem() as $sub) {
            if ($sub->price() > 0) {
                $money = $this->getBusySeasonPrice('large');
                $charge = Helper::getCurrencyData([
                    Warehouse::CURRENCY_USD => $money,
                    Warehouse::CURRENCY_CAD => 0,
                ], $this->chargeable->currency);

                $boxChargeItem = new ChargeItem(
                    static::getChargeName('CHARGE_NAME_BUSY_SEASON'),
                    $charge
                );
                $busyChargeItem->appendSub($boxChargeItem);
            }
        }

        return $busyChargeItem;
    }
}
