<?php

namespace App\Services\Business\Charge\Manager;

use App\Helper;
use App\Services\Business\Charge\ChargeItem;
use App\Services\Internal\UserPanel\UserPanelService;
use App\Warehouse;
use Carbon\Carbon;

class CustomerLabelManager extends BulkOutboundOrderManager
{
    public const PACKAGE_NAME_CUSTOMER_LABEL = 'customer_label';

    public function chargeItemsAtOnceParallel()
    {
        return collect([
            $this->getHandleCharge(),
            $this->getPackingCharge(),
        ])->filter(function ($item, $key) {
            return $item && $item->base() > 0;
        })->toArray();
    }

    public function chargeItemsAtOnce()
    {
        $service = app('user_panel');

        $trayCount = $this->getTrayCount();
        $packingMaterialCharge = 0;
        $packingMaterialCode = "UNDFN"; // 无包材
        $weight = $this->chargeable->weight;
        if ($this->chargeable->packingMaterial) {
            $packingMaterialCharge += $this->chargeable->packingMaterial->charge;
            $weight += $this->chargeable->packingMaterial->weight;
            $packingMaterialCode = $this->chargeable->packingMaterial->barcode ?? "UNDFN";
        }
        $orderItemsCount = 0;
        $orderItems = [];
        foreach ($this->chargeable->items as $item) {
            $orderItemsCount += $item->count;
            $orderItems[] = ['count' => $item->count, 'weight' => $item->commodity->weight ?? 0];
        }

        // 计费需要计算的额外参数
        $extraParam = [
            'order_items_count' => $orderItemsCount,
            'order_weight' => (float)$weight,
            'tray_count' => $trayCount,
            'packing_material_charge' => $packingMaterialCharge,
            'packing_material_code' => $packingMaterialCode,
            'order_items' => $orderItems,
            'chargeable_id' => (string)$this->chargeable->id,
            'chargeable_class' => get_class($this->chargeable),
            'order_type' => $this->chargeable->order_type,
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

        if ($this->chargeable->packingMaterial) {
            $charge += $this->chargeable->packingMaterial->charge;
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
        // 美金：第一步，超过货物总数1的额外数量，每件0.2美金（没有固定费用）
        // 加元：第一步，按订单内货物总数，货物总数为1的，继续收固定费用1美金，超过货物总数1的额外数量，每件0.3加元；
        $handleCharge = Helper::getCurrencyData([
            Warehouse::CURRENCY_USD => 0,
            Warehouse::CURRENCY_CAD => 1,
        ], $this->chargeable->currency);

        if ($this->chargeable->countItems() > 1) {
            $moreItems = $this->chargeable->countItems() - 1;
            $handleCharge += Helper::getCurrencyData([
                    Warehouse::CURRENCY_USD => 0.2,
                    Warehouse::CURRENCY_CAD => 0.3,
                ], $this->chargeable->currency) * $moreItems;
        }

        // 第二步，按订单重量，即现三方单的阶梯式计费，另外得到一个处理费总数（包含卡板计算得到的费用）；
        $charge = 0;

        $weight = $this->chargeable->weight;
        if ($this->chargeable->packingMaterial) {
            $weight += $this->chargeable->packingMaterial->weight;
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

        // TODO: 加币费用未确认
        //卡板（托盘）的处理费
        $perTrayCharge = Helper::getCurrencyData([
            Warehouse::CURRENCY_USD => 5,
            Warehouse::CURRENCY_CAD => 10,
        ], $this->chargeable->currency);
        $charge += $perTrayCharge * $this->getTrayCount();


        // 2026年12月1日之前加元沿用旧的计费逻辑（美元不管时间都使用最新价格：取 1、2 步费用之和为最终处理费，加元：只取第2步的价格）
        // @codingStandardsIgnoreLine
        if (Carbon::now()->lt(Helper::generateFutureTiming('2026-12-01', '新版处理费收取（加元）'))) {
            $handleCharge = Helper::getCurrencyData([
                Warehouse::CURRENCY_USD => $handleCharge + $charge,
                Warehouse::CURRENCY_CAD => $charge,
            ], $this->chargeable->currency);
        } else {
            // 2026年2月1日之后使用新的计费逻辑（美元使用最新价格：取 1、2 步费用之和为最终处理费，加元：以数额较大的那个为最终处理费）
            $handleCharge = Helper::getCurrencyData([
                Warehouse::CURRENCY_USD => $handleCharge + $charge,
                Warehouse::CURRENCY_CAD => max($handleCharge, $charge),
            ], $this->chargeable->currency);
        }

        return new ChargeItem(static::getChargeName('CHARGE_NAME_HANDLE'), $handleCharge, [
            'discount' => [
                'value' => $this->chargeable->getProcessingChargeDiscount(),
                'operator' => "*"
            ]
        ]);
    }
}
