<?php

namespace App\Services\Business\Inventory\StockTakeManager;

use App\AdminUser;
use App\Exceptions\LogicException;
use App\Helper;
use App\InboundOrderStocktakeItem;
use App\OrderItem;
use App\ReturnOrder;

class ReturnOrderStockTakeManager extends StockTakeManager
{
    /** @var ReturnOrder|null $returnOrder */
    public $returnOrder = null;

    public function getReturnOrder()
    {
        if (!isset($this->returnOrder)) {
            /** @var OrderItem $orderItem */
            $orderItem = OrderItem::query()->find($this->sourceId);
            $this->returnOrder = ReturnOrder::query()->find($orderItem->orderable_id);
        }
        return $this->returnOrder;
    }

    /**
     * 继承父类的验证操作
     * @return void
     * @throws LogicException
     */
    public function validateData(): void
    {
        parent::validateData();
        // 退件上架是要传递 长宽高重量属性的，在这里查看是否传递了
        foreach ($this->commodities as $commodity) {
            if (
                empty($commodity['length']) ||
                empty($commodity['width']) ||
                empty($commodity['height']) ||
                empty($commodity['weight'])
            ) {
                throw new LogicException(Helper::trans('return-order-stock-take-manager.validate-data.dimensions-required'));
            }
        }
    }

    /**
     * 保存前的处理
     * @return void
     */
    public function stockTakeBefore()
    {
        parent::stockTakeBefore();
        /** @var OrderItem $orderItem */
        $orderItem = OrderItem::query()->find($this->sourceId);

        /** @var ReturnOrder $order */
        $order = $orderItem->orderable;
        // 退件上架是要传递 长宽高重量属性的，在这里查看是否传递了
        foreach ($this->commodities as $commodity) {
            $length = $commodity['length'];
            $width = $commodity['width'];
            $height = $commodity['height'];
            $weight = $commodity['weight'];

            if ($orderItem->orderable_type == ReturnOrder::class) {
                [$actualLength, $actualWidth, $actualHeight] = \App\Helper::fixAllDimensions($length, $width, $height, 'put-away', $order);
                // 对实际长宽高进行校正
                if (!\App\Helper::isDimensionsCorrect($actualLength, $actualWidth, $actualHeight)) {
                    [$actualLength,$actualWidth,$actualHeight] = \App\Helper::dimensionsCorrect($actualLength, $actualWidth, $actualHeight);
                }

                $order->actualWeight = $weight;
                $order->actualLength = $actualLength;
                $order->actualWidth  = $actualWidth;
                $order->actualHeight = $actualHeight;

                // 保存当次获取到的长宽高重量
                $extendInfo = $order->extend_info;
                $extendInfo['actualWeight'] = $weight;
                $extendInfo['actualLength'] = $actualLength;
                $extendInfo['actualWidth'] = $actualWidth;
                $extendInfo['actualHeight'] = $actualHeight;
                $order->extend_info = $extendInfo;
                $order->save();
            }
        }
    }

    /**
     * 后续明细保存数据
     */
    public function stockTakeSave()
    {
        parent::stockTakeSave();
        $returnOrder = $this->getReturnOrder();
        /** @var AdminUser $user */
        $user = auth('admin')->user();
        // 在这里继续存放明细数据，头程能获取到更多的数据，所有在这里进行额外的存储
        foreach ($this->commodities as $commodity) {
            $modelItem = new InboundOrderStocktakeItem();
            $modelItem->stocktake_id = $this->stockTake->id;
            $modelItem->commodity_id = $commodity['id'];
            $modelItem->warehouse_id = $returnOrder->warehouse_id;
            $modelItem->count = $commodity['count'] ?? 0;
            $modelItem->unqualified_count = 0;
            $modelItem->put_item_count = 0;
            $modelItem->entry_max_count = 0;
            $modelItem->user_id = $user->id;
            $modelItem->save();
        }
        return $this->stockTake;
    }
}
