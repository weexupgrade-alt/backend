<?php

namespace Tests\Feature\Models;

use App\BulkCommodity;
use App\BulkOutboundOrder;
use App\BulkOutboundOrderDelivery;
use App\BulkOutboundOrderDeliveryBox;
use App\BulkOutboundOrderDeliveryBoxItem;
use App\BulkOutboundOrderDeliveryBoxShippingAdapter;
use App\PackingMaterial;
use App\ShippingOrder;
use App\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\FeatureTestCase;

class BulkOutboundOrderDeliveryBoxShippingAdapterTest extends FeatureTestCase
{
    use DatabaseTransactions;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $user = User::query()->first();
        $user->balance = 100;
        $user->credit = 100;
        $user->save();
        $this->user = $user;
        $this->mockUserPanel($user->getAttributes());
        $this->user = $user;
    }

    /**
     * 测试 Adapter 的 weight 应该就等于 box 的 getWeightAttribute
     */
    public function testWeight()
    {
        $commodity = factory(BulkCommodity::class)->create();
        $bulkOutboundOrder = factory(BulkOutboundOrder::class)->create([
            'type' => BulkOutboundOrder::TYPE_BILL_TO_THIRD
        ]);
        $delivery = factory(BulkOutboundOrderDelivery::class)->create([
            'order_id' => $bulkOutboundOrder->id
        ]);
        $box = factory(BulkOutboundOrderDeliveryBox::class)->create([
            'delivery_id' => $delivery->id,
        ]);
        $boxItem = factory(BulkOutboundOrderDeliveryBoxItem::class)->create([
            'box_id' => $box->id,
            'commodity_id' => $commodity->id,
            'count' => 1,
        ]);
        $order = new BulkOutboundOrderDeliveryBoxShippingAdapter($box, $delivery->getShippingChannel());
        $this->assertEquals($order->weight, $box->weight);
    }

    /**
     * 测试长度
     */
    public function testLength()
    {
        $bulkOrderTransport = factory(BulkOutboundOrder::class)->create([
            'type' => BulkOutboundOrder::TYPE_VC,
            'is_transport' => true,
        ]);
        $delivery = factory(BulkOutboundOrderDelivery::class)->create([
            'order_id' => $bulkOrderTransport->id
        ]);
        // 转运订单长宽高应该是硬编码的：61.0 * 45.7 * 40.6
        $box = factory(BulkOutboundOrderDeliveryBox::class)->create([
            'delivery_id' => $delivery->id,
        ]);
        $boxOrderTransport = new BulkOutboundOrderDeliveryBoxShippingAdapter($box, $delivery->getShippingChannel());
        $this->assertEquals($boxOrderTransport->length, 61.0);
        $this->assertEquals($boxOrderTransport->width, 45.7);
        $this->assertEquals($boxOrderTransport->height, 40.6);

        // 如果有包材，长宽高应该是包材的长宽高
        $bulkOrderWithPackingMaterial = factory(BulkOutboundOrder::class)->create([
            'type' => BulkOutboundOrder::TYPE_VC,
        ]);
        $delivery = factory(BulkOutboundOrderDelivery::class)->create([
            'order_id' => $bulkOrderWithPackingMaterial->id
        ]);
        $packingMaterial = factory(PackingMaterial::class)->create();
        $box = factory(BulkOutboundOrderDeliveryBox::class)->create([
            'delivery_id' => $delivery->id,
            'packing_material_id' => $packingMaterial->id,
        ]);
        $boxOrderTransport = new BulkOutboundOrderDeliveryBoxShippingAdapter($box, $delivery->getShippingChannel());
        $this->assertEquals($boxOrderTransport->length, $packingMaterial->length);
        $this->assertEquals($boxOrderTransport->width, $packingMaterial->width);
        $this->assertEquals($boxOrderTransport->height, $packingMaterial->height);

        //  非转运、未选择包材的订单装箱，长、宽取装箱产品中长、宽参数的最大值，高取所有装箱产品高度总和
        $commodity = factory(BulkCommodity::class)->create();
        $bulkOutboundOrder = factory(BulkOutboundOrder::class)->create([
            'type' => BulkOutboundOrder::TYPE_BILL_TO_THIRD
        ]);
        $delivery = factory(BulkOutboundOrderDelivery::class)->create([
            'order_id' => $bulkOutboundOrder->id
        ]);
        $box = factory(BulkOutboundOrderDeliveryBox::class)->create([
            'delivery_id' => $delivery->id,
        ]);
        factory(BulkOutboundOrderDeliveryBoxItem::class)->create([
            'box_id' => $box->id,
            'commodity_id' => $commodity->id,
            'count' => 1,
        ]);
        $order = new BulkOutboundOrderDeliveryBoxShippingAdapter($box, $delivery->getShippingChannel());
        $dimensions = ShippingOrder::getDimensions($box);
        $this->assertEquals($order->height, $dimensions['height']);
        $this->assertEquals($order->width, $dimensions['width']);
        $this->assertEquals($order->length, $dimensions['length']);
    }

    public function testCalcVolume()
    {
        $commodity = factory(BulkCommodity::class)->create();
        $bulkOutboundOrder = factory(BulkOutboundOrder::class)->create([
            'type' => BulkOutboundOrder::TYPE_BILL_TO_THIRD
        ]);
        $delivery = factory(BulkOutboundOrderDelivery::class)->create([
            'order_id' => $bulkOutboundOrder->id
        ]);
        $box = factory(BulkOutboundOrderDeliveryBox::class)->create([
            'delivery_id' => $delivery->id,
        ]);
        factory(BulkOutboundOrderDeliveryBoxItem::class)->create([
            'box_id' => $box->id,
            'commodity_id' => $commodity->id,
            'count' => 1,
        ]);
        $order = new BulkOutboundOrderDeliveryBoxShippingAdapter($box, $delivery->getShippingChannel());
        $this->assertEquals($order->calcVolume(), $order->height * $order->width * $order->length);
    }
}
