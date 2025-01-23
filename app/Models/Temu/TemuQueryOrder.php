<?php

namespace App\Models\Temu;

use App\Exceptions\LogicException;
use App\OutboundOrder;
use App\ShippingChannel;
use Illuminate\Support\Collection;

/**
 * Class TemuQueryOrder
 * @package App\Models\Temu
 * @property string $price_table
 * @property string $order_type
 * @property string $currency
 */
class TemuQueryOrder extends OutboundOrder
{
    protected Collection $items;

    protected object $mockOrderAddress;

    public function shipToAddress()
    {
        return $this->mockOrderAddress;
    }

    public function setMockOrderAddress(object $mockOrderAddress): void
    {
        $this->mockOrderAddress = $mockOrderAddress;
    }

    public function shipItems()
    {
        return $this->items;
    }

    public function setItems(Collection $items): void
    {
        $this->items = $items;
    }

    /**
     * @throws LogicException
     */
    public function chargeItems()
    {
        // 去掉渠道显性判断 PAC_SS 12. 费用项目是否为空
        /** @var ShippingChannel $shippingChannel */
        $shippingChannel = $this->getShippingChannel();
        if ($shippingChannel && $shippingChannel->isChargeEmpty($this)) { /** @phpstan-ignore-line */
            return [];
        }
        return $this->getChargeManager()->chargeItemsSelected();
    }


    /**
     * @throws LogicException
     */
    public function getChargeManager()
    {
        if (!$this->chargeManager) {
            $orderType = $this->getChargeOrderType();

            if (!$this->supportOrderType($orderType)) {
                throw new LogicException('不支持扣费的订单类型');
            }

            $this->chargeManager = $this->chargeItemsMap()[$orderType];
        }

        return $this->chargeManager;
    }

    public function getChargeOrderType()
    {
        if (!$this->chargeOrderType) {
            $this->chargeOrderType = $this->order_type ?? static::TYPE_OUTBOUND_ORDER;
        }

        return $this->chargeOrderType;
    }


    public function supportOrderType($orderType): bool
    {
        return in_array($orderType, [
            static::TYPE_OUTBOUND_ORDER,
//            static::TYPE_DIRECT_ORDER,
//            static::TYPE_RETURN_ORDER,
        ]);
    }

    public function chargeItemsMap(): array
    {
        return [
//            static::TYPE_DIRECT_ORDER => new App\services\Charge\Manager\OutboundOrderManager($this),
            static::TYPE_OUTBOUND_ORDER => new \App\Services\Charge\Manager\Temu\TemuQueryOrderManager($this),
//            static::TYPE_RETURN_ORDER => new Services\Charge\Manager\ReturnOrderClaimManager($this),
        ];
    }

    /**
     * @throws LogicException
     */
    public function setCurrency(): void
    {
        $model = $this;
        $model->currency = self::getCurrencyForCondition($model);
    }

    public function getCurrency(): string
    {
        return $this->currency;
    }
}
