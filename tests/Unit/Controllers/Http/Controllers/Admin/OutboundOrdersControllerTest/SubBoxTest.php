<?php

namespace OutboundOrdersControllerTest;

use App\BulkOutboundOrder;
use App\Commodity;
use App\Models\WarehouseStorageCommodityBacklog;
use App\OutboundOrderDeliveryBox;
use App\OutboundOrderDeliveryBoxItem;
use App\OutboundOrder;
use App\WarehouseStorage;
use Tests\Unit\UnitTestCase;

// @codingStandardsIgnoreStart
class SubBoxTest extends UnitTestCase
{
    public function testSubBox()
    {
        $url = 'admin.outbound-orders.subBox';
        $response = $this->adminSignIn()->post(route($url, [
            'id' => 'asd'
        ]));
        $response->assertStatus(400);
        $this->assertEquals("id 必须是个整数", $response->json('message'));

        $response = $this->adminSignIn()->post(route($url, [
            'id' => -1
        ]));
        $response->assertStatus(400);
        $this->assertEquals('id 参数不合法。', $response->json('message'));

        $order = factory(BulkOutboundOrder::class)->create([
            'order_type' => OutboundOrder::TYPE_TRANSFER,
        ]);
        $order->state = BulkOutboundOrder::STATE_WAITING_FOR_SUB_BOX;
        $order->save();

        $commodity = factory(Commodity::class)->create([
            'user_id' => $order->user_id
        ]);

        $order->items()->create([
            'commodity_id' => $commodity->id,
            'count' => 1,
        ]);

        $box = factory(OutboundOrderDeliveryBox::class)->create([
            'order_id' => $order->id
        ]);
        factory(OutboundOrderDeliveryBoxItem::class)->create([
            'box_id' => $box->id,
            'commodity_id' => $commodity->id,
            'count' => 1,
        ]);

        // 模拟几个业务类型的下架方案
        factory(WarehouseStorageCommodityBacklog::class)->create([
            'commodity_id' => $commodity->id,
            'count' => 1,
            'warehouse_id' => $order->warehouse_id,
            'source' => WarehouseStorageCommodityBacklog::SOURCE_COMMODITY_DISCARD,
            'source_id' => 123456789012345,
            'status' => WarehouseStorageCommodityBacklog::STATUS_DRAFT,
            'warehouses_storages_id' => factory(WarehouseStorage::class)->create(),
        ]);

        factory(WarehouseStorageCommodityBacklog::class)->create([
            'commodity_id' => $commodity->id,
            'count' => 1,
            'warehouse_id' => $order->warehouse_id,
            'source' => WarehouseStorageCommodityBacklog::SOURCE_ORDER,
            'source_id' => 543210987654321,
            'status' => WarehouseStorageCommodityBacklog::STATUS_DRAFT,
            'warehouses_storages_id' => factory(WarehouseStorage::class)->create(),
        ]);

        $response = $this->adminSignIn()->post(route($url, [
            'id' => $order->id
        ]));
        $response->assertStatus(422);
        $this->assertEquals('订单 item BarCode ： ' . $commodity->barcode . ' 锁定库存失败，需要数量 1 ， 锁定状态  ， 库存详情：总库存 0 ， 可用库存 0 ， 锁定数量 0 ， 其他业务锁定情况：commodity_discard: 123456789012345，锁定数量：1;outbound: 543210987654321，锁定数量：1;', $response->json('message'));
    }
}
// @codingStandardsIgnoreEnd
