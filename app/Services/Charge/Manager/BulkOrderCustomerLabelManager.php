<?php

namespace App\Services\Charge\Manager;

use App\Helper;
use App\Services\Charge\ChargeItem;
use App\Services\UserPanel\UserPanelService;
use App\Warehouse;

class BulkOrderCustomerLabelManager extends BulkOutboundOrderManager
{
    public const PACKAGE_NAME_CUSTOMER_LABEL = 'customer_label';

    public function chargeItemsAtOnce()
    {
        return collect([
            $this->getHandleCharge(),
            $this->getPackingCharge(),
        ])->filter(function ($item, $key) {
            return $item && $item->base() > 0;
        })->toArray();
    }
    public function chargeItemsAtOnceUserPanel()
    {
        $service = app('user_panel');

        $trayCount = $this->getTrayCount();
        $packingMaterialCharge = 0;
        $boxesWeights = [];
        foreach ($this->chargeable->deliveryBoxes() as $box) {
            if ($box->packingMaterial) {
                $packingMaterialCharge += $box->packingMaterial->charge;
            }
            $weight = $box->calculateBoxTotalWeight();
            if ($box->packingMaterial) {
                $weight += $box->packingMaterial->weight;
            }
            $boxesWeights[] = $weight;
        }

        // 计费需要计算的额外参数
        $extraParam = [
            'tray_count' => $trayCount,
            'packing_material_charge' => $packingMaterialCharge,
            'boxes_weights' => $boxesWeights,
            'chargeable_id' => $this->chargeable->id,
            'chargeable_class' => get_class($this->chargeable),
        ];
        return $service->getChargePackages(
            self::PACKAGE_NAME_CUSTOMER_LABEL,
            UserPanelService::PACKAGE_TYPE_OUTBOUND_ORDER,
            UserPanelService::CHARGE_TYPE_AT_ONCE,
            $this->chargeable->currency,
            $this->chargeable->user_id,
            $this->chargeable->warehouse_id,
            $extraParam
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
        // TODO: 加币费用未确认
        $perTrayCharge = Helper::getCurrencyData([
            Warehouse::CURRENCY_USD => 15,
            Warehouse::CURRENCY_CAD => 20,
        ], $this->chargeable->currency);
        $charge += $perTrayCharge * $this->getTrayCount();

        return new ChargeItem(static::getChargeName('CHARGE_NAME_PACKING'), $charge, [
            'discount' => [
                'value' => $this->chargeable->getPackageChargeDiscount(),
                'operator' => "*"
            ]
        ]);
    }

    public function getHandleCharge()
    {
        $charge = 0;

        foreach ($this->chargeable->deliveryBoxes() as $box) {
            $weight = $box->calculateBoxTotalWeight();
            if ($box->packingMaterial) {
                $weight += $box->packingMaterial->weight;
            }

            // TODO: 加币费用未确认
            if ($weight <= 500) {
                $charge += Helper::getCurrencyData([
                    Warehouse::CURRENCY_USD => 0.8,
                    Warehouse::CURRENCY_CAD => 4,
                ], $this->chargeable->currency);
            } elseif ($weight > 500 && $weight <= 1000) {
                $charge += Helper::getCurrencyData([
                    Warehouse::CURRENCY_USD => 1,
                    Warehouse::CURRENCY_CAD => 4,
                ], $this->chargeable->currency);
            } elseif ($weight > 1000 && $weight <= 2000) {
                $charge += Helper::getCurrencyData([
                    Warehouse::CURRENCY_USD => 1.5,
                    Warehouse::CURRENCY_CAD => 4,
                ], $this->chargeable->currency);
            } elseif ($weight > 2000 && $weight <= 3000) {
                $charge += Helper::getCurrencyData([
                    Warehouse::CURRENCY_USD => 1.8,
                    Warehouse::CURRENCY_CAD => 4,
                ], $this->chargeable->currency);
            } elseif ($weight > 3000 && $weight <= 5000) {
                $charge += Helper::getCurrencyData([
                    Warehouse::CURRENCY_USD => 2,
                    Warehouse::CURRENCY_CAD => 4,
                ], $this->chargeable->currency);
            } elseif ($weight > 5000 && $weight <= 10000) {
                $charge += Helper::getCurrencyData([
                    Warehouse::CURRENCY_USD => 2.5,
                    Warehouse::CURRENCY_CAD => 4,
                ], $this->chargeable->currency);
            } elseif ($weight > 10000 && $weight <= 15000) {
                $charge += Helper::getCurrencyData([
                    Warehouse::CURRENCY_USD => 3,
                    Warehouse::CURRENCY_CAD => 4,
                ], $this->chargeable->currency);
            } elseif ($weight > 15000 && $weight <= 20000) {
                $charge += Helper::getCurrencyData([
                    Warehouse::CURRENCY_USD => 3.5,
                    Warehouse::CURRENCY_CAD => 4,
                ], $this->chargeable->currency);
            } else {
                // $weight > 20000 && $weight <= 25000
                $charge += Helper::getCurrencyData([
                    Warehouse::CURRENCY_USD => 4,
                    Warehouse::CURRENCY_CAD => 4,
                ], $this->chargeable->currency);
                // > 25000 部分的重量，累加金额
                if ($weight > 25000) {
                    $money = ceil(($weight - 25000) / 5000) * 0.5;
                    $charge += Helper::getCurrencyData([
                        Warehouse::CURRENCY_USD => $money,
                        Warehouse::CURRENCY_CAD => 4,
                    ], $this->chargeable->currency);
                }
            }
        }

        // TODO: 加币费用未确认
        //卡板（托盘）的处理费
        $perTrayCharge = Helper::getCurrencyData([
            Warehouse::CURRENCY_USD => 5,
            Warehouse::CURRENCY_CAD => 10,
        ], $this->chargeable->currency);
        $charge += $perTrayCharge * $this->getTrayCount();

        return new ChargeItem(static::getChargeName('CHARGE_NAME_HANDLE'), $charge, [
            'discount' => [
                'value' => $this->chargeable->getProcessingChargeDiscount(),
                'operator' => "*"
            ]
        ]);
    }
}
