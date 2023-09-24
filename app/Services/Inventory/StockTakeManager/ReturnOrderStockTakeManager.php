<?php

namespace App\Services\Inventory\StockTakeManager;

use App\AdminUser;
use App\OrderItem;
use App\ReturnOrder;
use App\WarehouseEntriesStocktakeItem;
use App\WarehouseEntry;

class ReturnOrderStockTakeManager extends StockTakeManager
{
    /** @var ReturnOrder|null $returnOrder */
    public $returnOrder = null;

    /**
     * @return ReturnOrder
     */
    public function getReturnOrder()
    {
        if (!isset($this->returnOrder)) {
            /** @var OrderItem $orderItem */
            $orderItem = OrderItem::query()->find($this->sourceId);
            /** @var ReturnOrder returnOrder */
            $this->returnOrder = ReturnOrder::query()->find($orderItem->orderable_id);
        }
        return $this->returnOrder;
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
            $modelItem = new WarehouseEntriesStocktakeItem();
            $modelItem->stocktake_id = $this->stockTake->id;
            $modelItem->commodity_id = $commodity['id'];
            $modelItem->warehouse_id = $returnOrder->warehouse_id;
            $modelItem->count = $commodity['count'];
            $modelItem->unqualified_count = 0;
            $modelItem->put_item_count = 0;
            $modelItem->entry_max_count = 0;
            $modelItem->user_id = $user->id;
            $modelItem->save();
        }
        return $this->stockTake;
    }
}
