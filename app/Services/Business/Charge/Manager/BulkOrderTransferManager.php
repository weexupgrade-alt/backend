<?php

namespace App\Services\Business\Charge\Manager;

use App\BulkOutboundOrderDeliveryBoxShippingAdapter;
use App\Exceptions\LogicException;
use App\Helper;
use App\Services\Business\Charge\ChargeItem;
use App\Services\Internal\Notify\Feishu;
use App\Services\Internal\UserPanel\UserPanelService;
use App\Warehouse;

class BulkOrderTransferManager extends BulkOutboundOrderManager
{
    public const PACKAGE_NAME_TRANSFER = 'transfer';

    public function validate()
    {
        $shippingCharge = $this->getShippingCharge();
        $pickupSelfCharge = $this->getPickUpSelfCharge();

        // 运费与自提费必有一个
        if ($shippingCharge->base() <= 0 && $pickupSelfCharge->base() <= 0) {
            // @codingStandardsIgnoreLine
            $message = "大宗订单 " . $this->chargeable->getOrderId() . " 运费与自提费不可同时为0";
            Feishu::sendNotifyText($message, Feishu::LEVEL_INFO, [
                Feishu::TAG_EXCEPTION
            ]);
            throw new LogicException(
                Helper::trans("exceptions.common.message", [
                    'message' => $message
                ])
            );
        }
        return true;
    }

    public function chargeItemsAtOnce()
    {
        return collect([
            $this->getShippingCharge(),
            $this->getHandleCharge(),
            $this->getPackingCharge(),
            $this->getChangeBarcodeCharge(),
            $this->getCategoryCharge(),
            $this->getPickUpSelfCharge(),
            $this->getRemotePrice(),
            $this->getOverLongPrice(),
            $this->getOverWeightPrice(),
            $this->getOverLargePrice(),
            $this->getBusySeasonCharge()
        ])->filter(function ($item, $key) {
            return $item && $item->base() > 0;
        })->toArray();
    }

    public function chargeItemsAtOnceUserPanel()
    {
        $service = app('user_panel');

        $isTransport = $this->chargeable->canTransport();
        $trayCount = $this->getTrayCount();
        $boxes = [];
        $changesCount = 0;
        $packingMaterialCharge = 0;
        $baseShippingCharge = 0;

        $shippingChannelKey = $this->chargeable->shipping_channel_key;
        $isCustomChannel = $this->chargeable->isCustomChannel();
        $isTruckChannel = $this->chargeable->isTruckChannel();
        $postalCode = $this->chargeable->shipToAddress()->postal_code ?? '';
        $countryCode = $this->chargeable->shipToAddress()->country ?? '';

        $channel = $this->chargeable->getShippingChannel();

        foreach ($this->chargeable->items as $item) {
            if ($item->newBarcodes) {
                foreach ($item->newBarcodes as $newBarcode) {
                    $changesCount += $newBarcode->count;
                }
            }
        }
        foreach ($this->chargeable->boxes as $box) {
            if ($box->packingMaterial) {
                $packingMaterialCharge += $box->packingMaterial->charge;
            }
            $itemsCount = $box->items->count();
            $baseShippingCharge += $box->base_shipping_charge;

            $boxArr = [];

            if (!$this->chargeable->canTransport()) {
                $boxArr['items_count'] = $itemsCount ?? 0;
            }
            if ($channel) {
                // 参照 app/Services/Charge/Manager/BulkOutboundOrderManager.php#L152
                $adapter = new BulkOutboundOrderDeliveryBoxShippingAdapter($box, $channel);
                $boxArr['length'] = $adapter->length;
                $boxArr['width'] = $adapter->width;
                $boxArr['height'] = $adapter->height;
                $boxArr['weight'] = $adapter->weight;
                $boxArr['total_volume'] = $adapter->total_volume;
            }
            $boxes[] = $boxArr;
        }

        // 计费需要计算的额外参数
        $extraParam = [
            'shipping_channel_key' => $shippingChannelKey,
            'postal_code' => $postalCode,
            'country_code' => $countryCode,
            'is_custom_channel' => $isCustomChannel,
            'is_truck_channel' => $isTruckChannel,
            'is_transport' => $isTransport,
            'tray_count' => $trayCount,
            'boxes_count' => $this->chargeable->boxes->count(),
            'changes_count' => $changesCount,
            'packing_material_charge' => $packingMaterialCharge,
            'base_shipping_charge' => $baseShippingCharge,
            'boxes' => $boxes,
            'chargeable_id' => (string)$this->chargeable->id,
            'chargeable_class' => get_class($this->chargeable),
        ];
        $packageTable = $service->getChargePackages(
            self::PACKAGE_NAME_TRANSFER,
            UserPanelService::PACKAGE_TYPE_OUTBOUND_ORDER,
            UserPanelService::CHARGE_TYPE_AT_ONCE,
            $this->chargeable->currency,
            $this->chargeable->user_id,
            $this->chargeable->warehouse_id,
            $extraParam
        );

        return collect($packageTable)->filter(function ($item, $key) {
            return $item && $item->base() > 0;
        })->toArray();
    }

    public function getHandleCharge()
    {
        $chargeMoney = Helper::getCurrencyData([
            Warehouse::CURRENCY_USD => 3,
            Warehouse::CURRENCY_CAD => 6,
        ], $this->chargeable->currency);

        $charge = $chargeMoney * $this->chargeable->boxes->count();

        //卡板（托盘）的处理费
        $perTrayCharge = Helper::getCurrencyData([
            Warehouse::CURRENCY_USD => 5,
            Warehouse::CURRENCY_CAD => 20,
        ], $this->chargeable->currency);
        $charge += $perTrayCharge * $this->getTrayCount();

        return new ChargeItem(static::getChargeName('CHARGE_NAME_HANDLE'), $charge, [
            'discount' => [
                'value' => $this->chargeable->getProcessingChargeDiscount(),
                'operator' => "*"
            ]
        ]);
    }

    public function getPickUpSelfCharge()
    {
        $charge = 0;
        $trayCount = $this->chargeable->meta['tray_count'] ?? 0; // 托盘数量

        if ($this->chargeable->custom_channel == 1) {
            if ($this->chargeable->isTruckChannel()) { // 渠道为卡车，按每个托盘 $20 收取自提费
                $chargeMoney = Helper::getCurrencyData([
                    Warehouse::CURRENCY_USD => 20,
                    Warehouse::CURRENCY_CAD => 20,
                ], $this->chargeable->currency);
                $charge += $chargeMoney * $trayCount;
            } else {
                $chargeMoney = Helper::getCurrencyData([
                    Warehouse::CURRENCY_USD => 2,
                    Warehouse::CURRENCY_CAD => 3,
                ], $this->chargeable->currency);

                $charge += $chargeMoney * $this->chargeable->boxes->count();
            }
        }

        return new ChargeItem(static::getChargeName('CHARGE_NAME_PICKUP_SELF'), $charge, ['discount' => ['value' => $this->chargeable->getPickupSelfChargeDiscount(),
            'operator' => "*"]]);
    }

    public function getCategoryCharge()
    {
        if ($this->chargeable->canTransport()) {
            return null;
        }

        $charge = 0;
        // 品类数小于gateCount不计费
        $gateCount = 2;

        foreach ($this->chargeable->boxes as $box) {
            if ($box->items->count() <= $gateCount) {
                continue;
            }

            $currencyMoney = Helper::getCurrencyData([
                Warehouse::CURRENCY_USD => 1,
                Warehouse::CURRENCY_CAD => 1.5,
            ], $this->chargeable->currency);

            $charge += $currencyMoney * $box->items->count();
        }

        return new ChargeItem(static::getChargeName('CHARGE_NAME_CATEGORY'), $charge);
    }
}
