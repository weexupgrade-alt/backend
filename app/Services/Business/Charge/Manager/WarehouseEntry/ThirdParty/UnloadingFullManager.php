<?php

namespace App\Services\Business\Charge\Manager\WarehouseEntry\ThirdParty;

use App\Exceptions\LogicException;
use App\Helper;
use App\InboundOrder;
use App\Jobs\Charge\CompareChargeJob;
use App\Services\Business\Charge\ChargeItem;
use App\Services\Business\Charge\Manager\ChargeManager;
use App\Services\Internal\UserPanel\UserPanelService;
use App\Warehouse;
use Carbon\Carbon;

class UnloadingFullManager extends ChargeManager
{
    protected $chargesMap = [];
    protected $containerStandard = null;
    protected $chargeClass = null;

    public const PACKAGE_NAME_THIRDPARTY_FULL = 'thirdparty_full';
    public const PACKAGE_NAME_THIRDPARTY_PARTLY = 'thirdparty_partly';
    public const PACKAGE_NAME_THIRDPARTY_EXPRESS = 'thirdparty_express';

    public function __construct(InboundOrder $entry)
    {
        if (InboundOrder::TYPE_FULL == $entry->entry_type && !in_array($entry->load_type, [InboundOrder::LOAD_TYPE_FLOOR, InboundOrder::LOAD_TYPE_PALLET])) {
            throw new LogicException(Helper::trans('unloading-full.construct.invalid-load-type'));
        }

        $unloadingChargesMap = [
            InboundOrder::LOAD_TYPE_FLOOR => [
                '20GP' => Helper::getCurrencyData([
                    Warehouse::CURRENCY_USD => 300.00,
                    Warehouse::CURRENCY_CAD => 400.00,
                ], $entry->currency),
                '40GP' => Helper::getCurrencyData([
                    Warehouse::CURRENCY_USD => 450.00,
                    Warehouse::CURRENCY_CAD => 600.00,
                ], $entry->currency),
                '40HQ' => Helper::getCurrencyData([
                    Warehouse::CURRENCY_USD => 500.00,
                    Warehouse::CURRENCY_CAD => 650.00,
                ], $entry->currency),
                '45HQ' => Helper::getCurrencyData([
                    Warehouse::CURRENCY_USD => 550.00,
                    Warehouse::CURRENCY_CAD => 700.00,
                ], $entry->currency),
            ],
            InboundOrder::LOAD_TYPE_PALLET => [
                '20GP' => Helper::getCurrencyData([
                    Warehouse::CURRENCY_USD => 150.00,
                    Warehouse::CURRENCY_CAD => 400.00,
                ], $entry->currency),
                '40GP' => Helper::getCurrencyData([
                    Warehouse::CURRENCY_USD => 225.00,
                    Warehouse::CURRENCY_CAD => 600.00,
                ], $entry->currency),
                '40HQ' => Helper::getCurrencyData([
                    Warehouse::CURRENCY_USD => 250.00,
                    Warehouse::CURRENCY_CAD => 650.00,
                ], $entry->currency),
                '45HQ' => Helper::getCurrencyData([
                    Warehouse::CURRENCY_USD => 275.00,
                    Warehouse::CURRENCY_CAD => 700.00,
                ], $entry->currency),
            ],
        ];

        $this->chargesMap = [
            static::getChargeName('CHARGE_NAME_LIVE_UNLOADING') => [
                '20GP' => Helper::getCurrencyData([
                    Warehouse::CURRENCY_USD => 50.00,
                    Warehouse::CURRENCY_CAD => 200.00,
                ], $entry->currency),
                '40GP' => Helper::getCurrencyData([
                    Warehouse::CURRENCY_USD => 100.00,
                    Warehouse::CURRENCY_CAD => 300.00,
                ], $entry->currency),
                '40HQ' => Helper::getCurrencyData([
                    Warehouse::CURRENCY_USD => 100.00,
                    Warehouse::CURRENCY_CAD => 325.00,
                ], $entry->currency),
                '45HQ' => Helper::getCurrencyData([
                    Warehouse::CURRENCY_USD => 150.00,
                    Warehouse::CURRENCY_CAD => 350.00,
                ], $entry->currency),
            ],
            static::getChargeName('CHARGE_NAME_UNLOADING_BOXES') => [
                '20GP' => Helper::getCurrencyData([
                    Warehouse::CURRENCY_USD => 500,
                    Warehouse::CURRENCY_CAD => 250,
                ], $entry->currency),
                '40GP' => Helper::getCurrencyData([
                    Warehouse::CURRENCY_USD => 750,
                    Warehouse::CURRENCY_CAD => 650
                ], $entry->currency),
                '40HQ' => Helper::getCurrencyData([
                    Warehouse::CURRENCY_USD => 750,
                    Warehouse::CURRENCY_CAD => 650
                ], $entry->currency),
                '45HQ' => Helper::getCurrencyData([
                    Warehouse::CURRENCY_USD => 1000,
                    Warehouse::CURRENCY_CAD => 700
                ], $entry->currency),
            ],
            static::getChargeName('CHARGE_NAME_UNLOADING_SKUS') => [
                '20GP' => Helper::getCurrencyData([
                    Warehouse::CURRENCY_USD => 25,
                    Warehouse::CURRENCY_CAD => 25,
                ], $entry->currency),
                '40GP' => Helper::getCurrencyData([
                    Warehouse::CURRENCY_USD => 25,
                    Warehouse::CURRENCY_CAD => 25
                ], $entry->currency),
                '40HQ' => Helper::getCurrencyData([
                    Warehouse::CURRENCY_USD => 25,
                    Warehouse::CURRENCY_CAD => 25
                ], $entry->currency),
                '45HQ' => Helper::getCurrencyData([
                    Warehouse::CURRENCY_USD => 25,
                    Warehouse::CURRENCY_CAD => 25
                ], $entry->currency),
            ],
        ];

        if (InboundOrder::TYPE_FULL == $entry->entry_type) {
            $this->chargesMap[static::getChargeName('CHARGE_NAME_UNLOADING')] = $unloadingChargesMap[$entry->load_type];
        }

        $this->chargeable = $entry;
        $this->containerStandard = $entry->container_standard;
        $this->chargeClass = UserPanelService::TYPE_COMMON_COMMODITY;
    }

    public function getPackageNameMap($model)
    {
        $map = [
            UnloadingFullManager::class => static::PACKAGE_NAME_THIRDPARTY_FULL,
            UnloadingPartlyManager::class => static::PACKAGE_NAME_THIRDPARTY_PARTLY,
            UnloadingExpressManager::class => static::PACKAGE_NAME_THIRDPARTY_EXPRESS
        ];
        return $map[$model];
    }

    public function chargeItemsAtOnce()
    {
        return collect([
            $this->getUnloadingCharge(),
            $this->getLiveUnloadingCharge(),
            $this->getUnloadingBoxes(),
            $this->getUnloadingSkus(),
        ])->filter(function ($item, $key) {
            return $item && $item->base() > 0;
        })->toArray();
    }

    public function chargeItemsAtOnceUserPanel()
    {
        $service = app('user_panel');

        $arrivedTruckCount = 0;
        // 查看散卡头程是否有卡板数量, 如果有卡板数量且第一次上架，那么加币收取 5c 一托，美元不收取费用
        // 现在只有在卡车类型下 才填写的有卡板数量，所以这里加上卡车类型的限制
        if ($this instanceof UnloadingPartlyManager &&  $this->chargeable->is_truck == true && $this->chargeable->state != InboundOrder::STATE_ON_SHELVES) {
            $arrivedTruckCount = !empty($this->chargeable->arrived_truck_count) ? intval($this->chargeable->arrived_truck_count) : 0;
            if ($arrivedTruckCount > 0) {
                // 如果收取了这个费用， 记录下具体的箱数，以及订单id
                Helper::writeLog('warehouse-entry-charge', json_encode([
                    'type' => 'unloading-charge',
                    'order_id' => $this->chargeable->id,
                    'arrivedTruckCount' => $arrivedTruckCount,
                ]));
            }
        }
        // 计费需要计算的额外参数
        $extraParam = [
            'container_standard' => $this->containerStandard ?? "",
            'load_type' => $this->chargeable->load_type ?? "",
            'arrived_truck_count' => $arrivedTruckCount,
            'is_live_unloading' => $this->chargeable->has_live_unloading_charge ?? false,
            'boxes_count' => $this->chargeable->boxes()->count(),
            'items_count' => $this->chargeable->item_count,
            'skus_count' => $this->chargeable
                            ->items()
                            ->select('commodity_id')
                            ->get()
                            ->pluck('commodity_id')
                            ->unique()
                            ->count(),
            'chargeable_id' => (string)$this->chargeable->id,
            'chargeable_class' => get_class($this->chargeable),
        ];
        return $service->getChargePackages(
            $this->getPackageNameMap(get_class($this)),
            UserPanelService::PACKAGE_TYPE_INBOUND_ORDER,
            UserPanelService::CHARGE_TYPE_AT_ONCE,
            $this->chargeable->currency,
            $this->chargeable->user_id,
            $this->chargeable->warehouse_id,
            $extraParam
        );
    }

    public function executeChargeAtOnce($force = false)
    {
        $meta = $this->priceTable();
        $totalPrice = $this->totalPrice();
        $entryId = $this->chargeable->entryId;
        $trackingNumber = $this->chargeable->trackingNumber;
        // @codingStandardsIgnoreLine
        $message = '头程订单' . $entryId . '扣费, 货柜类型' . $this->containerStandard;
        $meta['eng_message'] = 'InboundOrder ' . $entryId . ' Charge, Container Type ' . $this->containerStandard;

        return $this->executeAtomicCharge($totalPrice, $message, $entryId, $trackingNumber, $meta, $force);
    }

    public function doChargeSuccess()
    {
        CompareChargeJob::dispatch($this->chargeable, $this->totalPrice())->onQueue('compare-charge');
    }

    public function getChargeDiscountWithName($chargeName, $operator = '*')
    {
        $service = app('user_panel');
        $discount = floatval($service->getOneDiscount(
            $this->chargeable->user_id,
            $this->chargeable->warehouse_id,
            UserPanelService::getDiscountTypeMap($this->chargeable),
            $chargeName,
            $this->chargeClass,
            UserPanelService::MODE_DEFAULT
        ));
        if ($discount != 0) {
            return ['operator' => $operator, 'value' => $discount];
        }
        return [];
    }

    // TODO 缺折扣
    public function getUnloadingCharge()
    {
        $name = static::getChargeName('CHARGE_NAME_UNLOADING');
        $charges = $this->chargesMap[$name];

        return new ChargeItem($name, $charges[$this->containerStandard]);
    }

    // TODO 缺折扣
    public function getLiveUnloadingCharge()
    {
        if (!$this->chargeable->has_live_unloading_charge) {
            return null;
        }

        $name = static::getChargeName('CHARGE_NAME_LIVE_UNLOADING');
        $charges = $this->chargesMap[$name];

        return new ChargeItem($name, $charges[$this->containerStandard]);
        // 无折扣 https://github.com/zipto/backend-app/issues/3206#issuecomment-2463684493
        // $discount = $this->getChargeDiscountWithName(UserPanelService::NAME_LIVE_UNLOADING, '+');
        // return new ChargeItem($name, $charges[$this->containerStandard], ['discount' => $discount]);
    }

    // TODO 缺折扣
    public function getUnloadingBoxes()
    {
        $name = static::getChargeName('CHARGE_NAME_UNLOADING_BOXES');
        $charges = $this->chargesMap[$name];
        $perBoxCharge = Helper::getCurrencyData([
            Warehouse::CURRENCY_USD => 0.5,
            Warehouse::CURRENCY_CAD => 0.6
        ], $this->chargeable->currency);

        // 20221028 客户82837无卸柜箱数附加费
        if ($this->chargeable->user_id == 82837) {
            $perBoxCharge = 0;
        }

        $maxBoxes = $charges[$this->containerStandard];
        $boxCount = $this->chargeable->boxes()->count();

        if ($boxCount <= $maxBoxes) {
            return null;
        }

        $charge = $perBoxCharge * ($boxCount - $maxBoxes);

        return new ChargeItem($name, $charge);
    }

    // TODO 缺折扣
    public function getUnloadingSkus()
    {
        $name = static::getChargeName('CHARGE_NAME_UNLOADING_SKUS');
        $charges = $this->chargesMap[$name];
        $perSKUCharge = Helper::getCurrencyData([
            Warehouse::CURRENCY_USD => 0.2,
            Warehouse::CURRENCY_CAD => 0.2,
        ], $this->chargeable->currency);
        $maxSKUs = 2;

        // 9月1日之前用旧版计费
        if (Carbon::now()->lt(Carbon::parse('2025-09-01'))) {
            $maxSKUs = $charges[$this->containerStandard];
            $perSKUCharge = Helper::getCurrencyData([
                Warehouse::CURRENCY_USD => 5,
                Warehouse::CURRENCY_CAD => 6
            ], $this->chargeable->currency);
        }

        $skuCount = $this->chargeable
            ->items()
            ->select('commodity_id')
            ->get()
            ->pluck('commodity_id')
            ->unique()
            ->count();

        if ($skuCount <= $maxSKUs) {
            return null;
        }

        $items_count = $this->chargeable->item_count;
        $charge = $perSKUCharge * $items_count;

        // 9月1日之前使用旧版计费
        if (Carbon::now()->lt(Carbon::parse('2025-09-01'))) {
            $charge = $perSKUCharge * ($skuCount - $maxSKUs);
        }

        return new ChargeItem($name, $charge);
    }
}
