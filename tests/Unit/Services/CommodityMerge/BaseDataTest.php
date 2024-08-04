<?php

namespace CommodityMerge;

use App\BulkCommodity;
use App\BulkOutboundOrder;
use App\BulkOutboundOrderDelivery;
use App\BulkOutboundOrderDeliveryItem;
use App\BulkWarehouseEntry;
use App\BulkWarehouseEntryBox;
use App\BulkWarehouseEntryBoxItem;
use App\Commodity;
use App\Models\WarehouseStorageTask;
use App\OrderItem;
use App\OutboundOrder;
use App\ReturnOrder;
use App\ReturnPlanEntry;
use App\ReturnPlanEntryBox;
use App\ReturnPlanEntryBoxItem;
use App\ReturnPlanEntryError;
use App\Services\CommodityMerge\BaseData;
use App\WarehouseEntry;
use App\WarehouseEntryBox;
use App\WarehouseEntryBoxItem;
use Tests\Unit\UnitTestCase;

class BaseDataTest extends UnitTestCase
{
    public function testGetBuCommodityIds()
    {
        $userId = 80000;
        $warehouseId = 1;

        $commodity = factory(Commodity::class)->create([
            'user_id' => $userId,
        ]);
        $bulkCommodity = factory(BulkCommodity::class)->create([
            'user_id' => $userId,
        ]);

        // 测试小包头程单
        $entry = factory(WarehouseEntry::class)->create([
            'user_id' => $userId,
            'warehouse_id' => $warehouseId,
        ]);
        $entryBox = factory(WarehouseEntryBox::class)->create([
            'entry_id' => $entry->id,
        ]);
        $entryBoxItem = factory(WarehouseEntryBoxItem::class)->create([
           'commodity_id' => $commodity->id,
           'box_id' => $entryBox->id,
        ]);
        $commodityList = BaseData::getBuCommodityIds(WarehouseEntry::class, $entry->id);
        $this->assertEquals($commodityList[0], $commodity->id);

        // 测试大宗
        $bulkEntry = factory(BulkWarehouseEntry::class)->create([
            'user_id' => $userId,
            'warehouse_id' => $warehouseId,
        ]);
        $bulkEntryBox = factory(BulkWarehouseEntryBox::class)->create([
            'entry_id' => $bulkEntry->id,
        ]);
        $bulkEntryBoxItem = factory(BulkWarehouseEntryBoxItem::class)->create([
            'commodity_id' => $bulkCommodity->id,
            'box_id' => $bulkEntryBox->id,
        ]);
        $bulkCommodityList = BaseData::getBuCommodityIds(BulkWarehouseEntry::class, $bulkEntry->id);
        $this->assertEquals($bulkCommodityList[0], $bulkCommodity->id);

        // 测试小包出库单
        $order = factory(OutboundOrder::class)->create([
            'user_id' => $userId,
            'warehouse_id' => $warehouseId
        ]);
        $orderItem = factory(OrderItem::class)->create([
            'orderable_id' => $order->id,
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodity->id,
        ]);
        $outboundCommodityList = BaseData::getBuCommodityIds(OutboundOrder::class, $order->id);
        $this->assertEquals($outboundCommodityList[0], $commodity->id);

        // 测试大宗出库单
        $order = factory(BulkOutboundOrder::class)->create([
            'user_id' => $userId,
            'warehouse_id' => $warehouseId,
        ]);
        $orderDelivery = factory(BulkOutboundOrderDelivery::class)->create([
           'order_id' => $order->id,
        ]);
        $orderDeliveryItem = factory(BulkOutboundOrderDeliveryItem::class)->create([
            'delivery_id' => $orderDelivery->id,
            'commodity_id' => $bulkCommodity->id,
        ]);
        $bulkOutboundCommodityList = BaseData::getBuCommodityIds(BulkOutboundOrder::class, $order->id);
        $this->assertEquals($bulkOutboundCommodityList[0], $bulkCommodity->id);

        // 测试一个任务
        $task = factory(WarehouseStorageTask::class)->create([
           'commodity_id' => $commodity->id,
        ]);
        $taskCommodityList = BaseData::getBuCommodityIds(WarehouseStorageTask::class, $task->id);
        $this->assertEquals($taskCommodityList[0], $commodity->id);

        // 测试一个退件订单
        $order = factory(ReturnOrder::class)->create([
            'warehouse_id' => $warehouseId,
            'user_id' => $userId,
        ]);
        $orderItem = factory(OrderItem::class)->create([
            'orderable_id' => $order->id,
            'orderable_type' => ReturnOrder::class,
            'commodity_id' => $commodity->id,
        ]);
        $commodityList = BaseData::getBuCommodityIds(ReturnOrder::class, $order->id);
        $this->assertEquals($commodityList[0], $commodity->id);

        // 测试一个退仓订单
        $order = factory(ReturnPlanEntry::class)->create([
            'user_id' => $userId,
            'warehouse_id' => $warehouseId,
        ]);
        $box = factory(ReturnPlanEntryBox::class)->create([
            'entry_id' => $order->id,
        ]);
        $boxItem = factory(ReturnPlanEntryBoxItem::class)->create([
            'box_id' => $box->id,
            'commodity_id' => $bulkCommodity->id,
        ]);
        $commodityList = BaseData::getBuCommodityIds(ReturnPlanEntry::class, $order->id);
        $this->assertEquals($commodityList[0], $bulkCommodity->id);

        // 测试一个退仓错误订单
        $order = factory(ReturnPlanEntry::class)->create([
            'user_id' => $userId,
            'warehouse_id' => $warehouseId,
        ]);
        $box = factory(ReturnPlanEntryBox::class)->create([
            'entry_id' => $order->id,
            'trackingNumber' => '223344',
        ]);
        $boxItem = factory(ReturnPlanEntryBoxItem::class)->create([
            'box_id' => $box->id,
            'commodity_id' => $bulkCommodity->id,
        ]);
        $entryError = factory(ReturnPlanEntryError::class)->create([
           'tracking' => '223344',
           'entry_id' => $order->id,
        ]);
        $commodityList = BaseData::getBuCommodityIds(ReturnPlanEntryError::class, $entryError->id);
        $this->assertEquals($commodityList[0], $bulkCommodity->id);
    }
}
