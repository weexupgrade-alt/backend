<?php

namespace App\Services\Charge\Manager;

use App\Helper;
use LogicException;
use App\Services\Charge\ChargeItem;

class TruckServiceManager extends ChargeManager
{
    protected $message_head = '卡车服务扣费';
    protected $invoice = [];

    public function executeChargeAtOnce()
    {
        $total_price = $this->totalPrice();
        $message = $this->getMessage();
        $order_id = $this->getOrderId();
        $tracking = $this->getTracking();
        $meta = $this->getChargeTable();

        Helper::WriteLog('truck-service-charge', '[orderId]' . $order_id . '[orderType]' . $tracking . '[meta]' . json_encode($meta));
        return $this->executeAtomicCharge($total_price, $message, $order_id, $tracking, $meta);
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
        $detail = $this->message_head . ',';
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
        $charge_items = [];
        foreach ($this->getChargeTable() as $item) {
            $charge_items[] = $this->tableItemToChargeItem($item);
        }
        return $charge_items;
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
    public function convertName(string $name): string
    {
        switch ($name) {
            case '超重(38,000-40,000lb)':
            case '超重(40,000-42,000lb)':
            case '超重(42,000-44,000lb)':
            case '超重(44,000-48,000lb)':
            case '超重(42,000-46,000lb)':
            case '超重(46,000-48,000lb)':
                return '超重费';
            default:
                return $name;
        }
    }
}
