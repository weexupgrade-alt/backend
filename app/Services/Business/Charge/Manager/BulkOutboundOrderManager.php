<?php

namespace App\Services\Business\Charge\Manager;

use App\TransferOrderDeliveryBoxShippingAdapter;
use App\Exceptions\LogicException;
use App\Helper;
use App\Jobs\Charge\CompareChargeJob;
use App\OutboundOrder;
use App\Services\Business\Charge\ChargeItem;
use App\Services\Business\Charge\ChargeItemWithReduce;
use App\Warehouse;
use Carbon\Carbon;

/**
 * 三方上传、三方直连、批量转运仍在继承此 Manager
 */
class BulkOutboundOrderManager extends ChargeManager
{
    private $subDays;

    private $extraPriceByBoxId = [];

    public function __construct(OutboundOrder $bulkOrder)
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
        // @codingStandardsIgnoreLine
        $message = '订单' . $orderId . '扣费';
        $meta['eng_message'] = 'OutboundOrder ' . $orderId . ' Charge';

        return $this->executeAtomicCharge($totalPrice, $message, $orderId, $trackingNumber, $meta, $force);
    }

    protected function getTrayCount()
    {
        return $this->chargeable->meta['tray_count'] ?? 0;
    }

    public function doChargeSuccess()
    {
        CompareChargeJob::dispatch($this->chargeable, $this->totalPrice())->onQueue('compare-charge');
    }

    public function getPackingCharge()
    {
        $charge = 0;

        foreach ($this->chargeable->boxes as $box) {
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

        if (!$this->chargeable->custom_channel) { //自提不收取
            foreach ($this->chargeable->boxes as $box) {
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
            Warehouse::CURRENCY_CAD => 0.6,
        ], $this->chargeable->currency);

        foreach ($this->chargeable->items as $item) {
            if ($item->newBarcodes) {
                foreach ($item->newBarcodes as $newBarcode) {
                    $charge += $perTagCharge * $newBarcode->count;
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

        foreach ($this->chargeable->boxes as $box) {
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
        $order = new TransferOrderDeliveryBoxShippingAdapter($box, $channel);
        $extraData = $channel->getExtraPrice($order, true);

        $channel->getShippingPrice($order);
        $extraData['chargeable'] = $channel->getChargeable();
        $extraData['remote_extra_price'] = $channel->getRemoteExtraPrice($order);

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
        $channel = $this->chargeable->getShippingChannel();
        if ($channel) {
            foreach ($this->chargeable->boxes as $box) {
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
        $channel = $this->chargeable->getShippingChannel();
        if ($channel) {
            foreach ($this->chargeable->boxes as $box) {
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
        $channel = $this->chargeable->getShippingChannel();
        if ($channel) {
            foreach ($this->chargeable->boxes as $box) {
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
        $channel = $this->chargeable->getShippingChannel();
        if ($channel) {
            foreach ($this->chargeable->boxes as $box) {
                $order = new TransferOrderDeliveryBoxShippingAdapter($box, $channel);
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
        $busyChargeItem = new ChargeItemWithReduce(static::getChargeName('CHARGE_NAME_BUSY_SEASON'), 0);
        $channel = $this->chargeable->getShippingChannel();
        if ($channel) {
            $channelPrice = $channel->getBusySeasonPrice();
            $calcType = $channelPrice['calculate_type'] ?? '';

            if ($calcType == 'over_price') {
                $overLongPrice = $this->getOverLongPrice();
                $overWeightPrice = $this->getOverWeightPrice();
                $overLargePrice = $this->getOverLargePrice();

                // 遍历每个 box，判断是否超长超重
                $longWeightBox = array_merge($overLongPrice->getSubItem(), $overWeightPrice->getSubItem());
                foreach ($longWeightBox as $sub) {
                    if ($sub->price() > 0) {
                        $charge = $this->getBusySeasonOverPrice($channelPrice, 'long_weight');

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
                        $charge = $this->getBusySeasonOverPrice($channelPrice, 'large');

                        $boxChargeItem = new ChargeItem(
                            static::getChargeName('CHARGE_NAME_BUSY_SEASON'),
                            $charge
                        );
                        $busyChargeItem->appendSub($boxChargeItem);
                    }
                }
            }

            if ($calcType == 'weight_stage') {
                foreach ($this->chargeable->boxes as $box) {
                    $extraData = $this->getExtraPriceByBox($box, $channel);
                    $shippingZone = array_get($extraData, 'chargeable.zone');
                    $shippingWeight = array_get($extraData, 'chargeable.weight');
                    $isRemote = $extraData['remote_extra_price'] > 0;
                    $charge = $this->getBusySeasonWeightStage($channelPrice, $shippingZone, $shippingWeight, $isRemote);
                    if ($charge > 0) {
                        $boxChargeItem = new ChargeItem(
                            static::getChargeName('CHARGE_NAME_BUSY_SEASON'),
                            $charge
                        );
                        $busyChargeItem->appendSub($boxChargeItem);
                    }
                }
            }
        }

        return $busyChargeItem;
    }
}
