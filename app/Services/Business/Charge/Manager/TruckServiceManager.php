<?php

namespace App\Services\Business\Charge\Manager;

use App\Exceptions\LogicException;
use App\Helper;
use App\Services\Business\Charge\ChargeItem;

class TruckServiceManager extends ChargeManager
{
    protected $messageHead = '卡车服务扣费';
    protected $invoice = [];


    public function executeChargeAtOnce($force = false)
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
        return $this->executeAtomicCharge($totalPrice, $message, $orderId, $tracking, $meta, $force);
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
            throw new LogicException(Helper::trans('truck-service-manager.table-item-to-charge-item.invalid-item'));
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
