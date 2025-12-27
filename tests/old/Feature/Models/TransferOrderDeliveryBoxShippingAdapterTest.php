<?php

namespace Tests\Feature\Models;

use App\Commodity;
use App\OutboundOrder;
use App\OutboundOrderDeliveryBox;
use App\OutboundOrderDeliveryBoxItem;
use App\PackingMaterial;
use App\ShippingOrder;
use App\TransferOrderDeliveryBoxShippingAdapter;
use App\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\old\FeatureTestCase;

class TransferOrderDeliveryBoxShippingAdapterTest extends FeatureTestCase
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
        $commodity = factory(Commodity::class)->create();
        $bulkOutboundOrder = factory(OutboundOrder::class)->create([
            'order_type' => OutboundOrder::TYPE_TRANSFER
        ]);
        $box = factory(OutboundOrderDeliveryBox::class)->create([
           'order_id' => $bulkOutboundOrder->id
        ]);
        factory(OutboundOrderDeliveryBoxItem::class)->create([
            'box_id' => $box->id,
            'commodity_id' => $commodity->id,
            'count' => 1,
        ]);
        $order = new TransferOrderDeliveryBoxShippingAdapter($box, $bulkOutboundOrder->getShippingChannel());
        $this->assertEquals($order->weight, $box->weight);
    }

    /**
     * 测试长度
     */
    public function testLength()
    {
        $bulkOrderTransport = factory(OutboundOrder::class)->create([
            'order_type' => OutboundOrder::TYPE_TRANSFER,
            'is_transport' => true,
        ]);
        // 转运订单长宽高应该是硬编码的：61.0 * 45.7 * 40.6
        $box = factory(OutboundOrderDeliveryBox::class)->create([
            'order_id' => $bulkOrderTransport->id
        ]);
        $boxOrderTransport = new TransferOrderDeliveryBoxShippingAdapter($box, $bulkOrderTransport->getShippingChannel());
        $this->assertEquals($boxOrderTransport->length, 61.0);
        $this->assertEquals($boxOrderTransport->width, 45.7);
        $this->assertEquals($boxOrderTransport->height, 40.6);

        // 如果有包材，长宽高应该是包材的长宽高
        $bulkOrderWithPackingMaterial = factory(OutboundOrder::class)->create(attributes: [
            'order_type' => OutboundOrder::TYPE_TRANSFER,
        ]);
        $packingMaterial = factory(PackingMaterial::class)->create();
        $box = factory(OutboundOrderDeliveryBox::class)->create([
            'order_id' => $bulkOrderWithPackingMaterial->id,
            'packing_material_id' => $packingMaterial->id,
        ]);
        $boxOrderTransport = new TransferOrderDeliveryBoxShippingAdapter($box, $bulkOrderWithPackingMaterial->getShippingChannel());
        $this->assertEquals($boxOrderTransport->length, $packingMaterial->length);
        $this->assertEquals($boxOrderTransport->width, $packingMaterial->width);
        $this->assertEquals($boxOrderTransport->height, $packingMaterial->height);

        //  非转运、未选择包材的订单装箱，长、宽取装箱产品中长、宽参数的最大值，高取所有装箱产品高度总和
        $commodity = factory(Commodity::class)->create();
        $bulkOutboundOrder = factory(OutboundOrder::class)->create([
            'order_type' => OutboundOrder::TYPE_TRANSFER,
        ]);
        $box = factory(OutboundOrderDeliveryBox::class)->create([
           'order_id' => $bulkOutboundOrder->id
        ]);
        factory(OutboundOrderDeliveryBoxItem::class)->create([
            'box_id' => $box->id,
            'commodity_id' => $commodity->id,
            'count' => 1,
        ]);
        $order = new TransferOrderDeliveryBoxShippingAdapter($box, $bulkOutboundOrder->getShippingChannel());
        $dimensions = ShippingOrder::getDimensions($box);
        $this->assertEquals($order->height, $dimensions['height']);
        $this->assertEquals($order->width, $dimensions['width']);
        $this->assertEquals($order->length, $dimensions['length']);
    }

    public function testCalcVolume()
    {
        $commodity = factory(Commodity::class)->create();
        $bulkOutboundOrder = factory(OutboundOrder::class)->create([
            'order_type' => OutboundOrder::TYPE_TRANSFER
        ]);
        $box = factory(OutboundOrderDeliveryBox::class)->create([
            'order_id' => $bulkOutboundOrder->id
        ]);
        factory(OutboundOrderDeliveryBoxItem::class)->create([
            'box_id' => $box->id,
            'commodity_id' => $commodity->id,
            'count' => 1,
        ]);
        $order = new TransferOrderDeliveryBoxShippingAdapter($box, $bulkOutboundOrder->getShippingChannel());
        $this->assertEquals($order->calcVolume(), $order->height * $order->width * $order->length);
    }

    public function testLabelMd5()
    {
        $commodity = factory(Commodity::class)->create();
        $bulkOutboundOrder = factory(OutboundOrder::class)->create([
            'order_type' => OutboundOrder::TYPE_TRANSFER
        ]);
        $box = factory(OutboundOrderDeliveryBox::class)->create([
            'order_id' => $bulkOutboundOrder->id
        ]);
        factory(OutboundOrderDeliveryBoxItem::class)->create([
            'box_id' => $box->id,
            'commodity_id' => $commodity->id,
            'count' => 1,
        ]);

        $channel = $box->order->getShippingChannel();
        $order = new TransferOrderDeliveryBoxShippingAdapter($box, $channel);
        $api = $channel->getApiClassInstance($order);

        // 三方支付
        if ($box->isBillThirdParty()) {
            $api->setBillThirdPartyInApi($box->order->order_type);
        }
        $res = $this->invokePrivateMethod($api, 'getLabelMd5Suffix');
        $this->assertEquals('', $res);
        $box->label_md5 = 'test-md5';
        $box->save();
        $order->label_md5 = $box->label_md5;
        $res = $this->invokePrivateMethod($api, 'getLabelMd5Suffix');
        $this->assertEquals('test-md5', $res);
    }
}
