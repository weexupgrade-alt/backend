<?php

namespace App\Services\Charge\Manager;

use App\Helper;
use App\Exceptions\LogicException;
use App\Services\Charge\ChargeItem;

class TruckServiceManager extends ChargeManager
{
    protected $messageHead = '卡车服务扣费';
    protected $invoice = [];

    public const CHRAGE_NAME_TRUCK_DRAYAGE = 'TRUCK/DRAYAGE';
    public const CHRAGE_NAME_TRUCK_CHASSIS = 'TRUCK/CHASSIS';
    public const CHRAGE_NAME_TRUCK_TRI_AXLE = 'TRUCK/TRI_AXLE';
    public const CHRAGE_NAME_TRUCK_OVERWEIGHT = 'TRUCK/OVERWEIGHT';
    public const CHRAGE_NAME_TRUCK_HAZMATSURCHARGE = 'TRUCK/HAZMATSURCHARGE';
    public const CHRAGE_NAME_TRUCK_STORAGE = 'STORAGE';
    public const CHRAGE_NAME_TRUCK_SHIPPING = 'SHIPPING';
    public const CHRAGE_NAME_TRUCK_PICK_SELF = 'PICKUP_SELF'; // 自提费
    public const CHRAGE_NAME_TRUCK_MANIPULATE = 'UNLOADING'; // 仓库操作费

    public function executeChargeAtOnce()
    {
        $totalPrice = $this->totalPrice();
        $message = $this->getMessage();
        $orderId = $this->getOrderId();
        $tracking = $this->getTracking();
        $meta = $this->getChargeTable();

        Helper::WriteLog(
            'truck-service-charge',
            '[orderId]' . $orderId . '[orderType]' . $tracking . '[meta]' . json_encode($meta)
        );
        return $this->executeAtomicCharge($totalPrice, $message, $orderId, $tracking, $meta);
    }
    public function getChargeTable(): array
    {
        return [];
    }
    public function totalPrice(): float
    {
        return $this->chargeable->getPrice();
    }
    public function getMessage(): string
    {
        $detail = $this->messageHead . ',';
        foreach ($this->getChargeTable() as $item) {
            $detail .= $item['chinese_name'];
            $detail .= ":";
            $detail .= $item['final_price'];
            $detail .= ",";
        }
        return rtrim($detail, ',');
    }
    public function getOrderId(): string
    {
        return (string)$this->chargeable->getOrderId();
    }
    public function getTracking(): string
    {
        return $this->chargeable::class;
    }
    public function chargeTableToChargeItems(): array
    {
        $chargeItems = [];
        foreach ($this->getChargeTable() as $item) {
            $chargeItems[] = $this->tableItemToChargeItem($item);
        }
        return $chargeItems;
    }
    public function tableItemToChargeItem(array $item): ChargeItem
    {
        if (!isset($item['chinese_name']) || !isset($item['final_price'])) {
            throw new LogicException("传入的扣费项目有误");
        }
        return new ChargeItem($this->convertName($item['chinese_name']), $item['final_price']);
    }
    public function chargeItemsAtOnce(): array
    {
        return collect(
            $this->chargeTableToChargeItems(),
        )->filter(function (ChargeItem $item) {
            return $item->base() > 0;
        })->toArray();
    }
    public static function getChargeItemName(string $name): string
    {
        $itemName = null;
        if ($name == 'drayage') {
            $itemName = self::CHRAGE_NAME_TRUCK_DRAYAGE;
        }
        if ($name == 'chassis') {
            $itemName = self::CHRAGE_NAME_TRUCK_CHASSIS;
        }
        if ($name == 'tri-axle') {
            $itemName = self::CHRAGE_NAME_TRUCK_TRI_AXLE;
        }
        if ($name == 'hazamat') {
            $itemName = self::CHRAGE_NAME_TRUCK_HAZMATSURCHARGE;
        }
        if ($name == 'overweight') {
            $itemName = self::CHRAGE_NAME_TRUCK_OVERWEIGHT;
        }
        if ($name == 'shipping') {
            $itemName = self::CHRAGE_NAME_TRUCK_SHIPPING;
        }
        if ($name == 'storage') {
            $itemName = self::CHRAGE_NAME_TRUCK_STORAGE;
        }
        if ($name == 'manipulate') {
            $itemName = self::CHRAGE_NAME_TRUCK_MANIPULATE;
        }
        if ($name == 'custom') {
            $itemName = self::CHRAGE_NAME_TRUCK_PICK_SELF;
        }
        if (is_null($itemName)) {
            throw new LogicException("未找到扣费项目");
        }
        return $itemName;
    }
    public function convertName(string $name): string
    {
        switch ($name) {
            case '卡车/超重(38,000-40,000lb)':
            case '卡车/超重(40,000-42,000lb)':
            case '卡车/超重(42,000-44,000lb)':
            case '卡车/超重(44,000-48,000lb)':
            case '卡车/超重(42,000-46,000lb)':
            case '卡车/超重(46,000-48,000lb)':
                return '卡车/超重费';
            default:
                return $name;
        }
    }
}
