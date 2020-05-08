<?php

namespace Tests\Unit;

use App\Exceptions\StateMachineException;
use App\OutboundOrder;
use Tests\TestCase;
use Illuminate\Foundation\Testing\DatabaseMigrations;

class OutboundOrderTest extends TestCase
{
    use DatabaseMigrations;

    public function testCreateOutboundOrder() {
        $user = factory(\App\User::class)->create();

        $order = new OutboundOrder();
        $order->user_id = $user->id;
        $order->save();

        $this->assertEquals(OutboundOrder::STATE_DRAFT, $order->state);
        $this->assertTrue($order->canRunEvent('confirm'));
        $this->assertFalse($order->canRunEvent('sort'));

        $this->expectException(StateMachineException::class);
        $order->canRunEvent('asdas');

        $order->runEvent('confirm');
        $this->assertEquals(OutboundOrder::STATE_WAITING_FOR_SORT, $order->state);
    }

    public function testDHLGroundPrice()
    {
        $address = factory(\App\OrderAddress::class)->create([
            'postal_code' => '911'
        ]);

        $order = $address->order;

        $commodity = factory(\App\Commodity::class)->create([
            'weight' => 245
        ]);

        $orderItem = new \App\OrderItem();
        $orderItem->commodity_id = $commodity->id;
        $orderItem->count = 1;

        $order->items()->save($orderItem);
        $order->shipping_channel_key = 'DHL_EC_Ground';
        $order->save();

        $order = \App\OutboundOrder::find($order->id);
        $this->assertEquals(2.75, $order->getShippingPrice());
    }

    public function testUPSMIPrice()
    {
        $address = factory(\App\OrderAddress::class)->create([
            'postal_code' => '911'
        ]);

        $order = $address->order;

        $commodity = factory(\App\Commodity::class)->create([
            'weight' => 245
        ]);

        $orderItem = new \App\OrderItem();
        $orderItem->commodity_id = $commodity->id;
        $orderItem->count = 1;

        $order->items()->save($orderItem);
        $order->shipping_channel_key = 'UPS_Expedited_Mail_Innovation_Exp';
        $order->save();

        $order = \App\OutboundOrder::find($order->id);
        $this->assertEquals(2.95, $order->getShippingPrice());
    }

    public function testDHL_EC_Expedited()
    {
        $address = factory(\App\OrderAddress::class)->create([
            'postal_code' => '911'
        ]);

        $order = $address->order;

        $commodity = factory(\App\Commodity::class)->create([
            'weight' => 245
        ]);

        $orderItem = new \App\OrderItem();
        $orderItem->commodity_id = $commodity->id;
        $orderItem->count = 1;

        $order->items()->save($orderItem);
        $order->shipping_channel_key = 'DHL_EC_Expedited';
        $order->save();

        $order = \App\OutboundOrder::find($order->id);
        $this->assertEquals(2.95, $order->getShippingPrice());
    }

    public function testDHLGroundPlusPrice()
    {
        $address = factory(\App\OrderAddress::class)->create([
            'postal_code' => '911'
        ]);

        $order = $address->order;

        $commodity = factory(\App\Commodity::class)->create([
            'weight' => 2450
        ]);

        $orderItem = new \App\OrderItem();
        $orderItem->commodity_id = $commodity->id;
        $orderItem->count = 1;

        $order->items()->save($orderItem);
        $order->shipping_channel_key = 'DHL_EC_Ground_PLUS';
        $order->save();

        $order = \App\OutboundOrder::find($order->id);
        $this->assertEquals(12.2, $order->getShippingPrice());
    }

    public function testDHLGroundMaxPrice()
    {
        $address = factory(\App\OrderAddress::class)->create([
            'postal_code' => '911'
        ]);

        $order = $address->order;

        $commodity = factory(\App\Commodity::class)->create([
            'weight' => 2450
        ]);

        $orderItem = new \App\OrderItem();
        $orderItem->commodity_id = $commodity->id;
        $orderItem->count = 1;

        $order->items()->save($orderItem);
        $order->shipping_channel_key = 'DHL_EC_Expedited_Max';
        $order->save();

        $order = \App\OutboundOrder::find($order->id);
        $this->assertEquals(16.16, $order->getShippingPrice());
    }


    public function testUpsGroundPrice()
    {
        $address = factory(\App\OrderAddress::class)->create([
            'postal_code' => '96817'
        ]);

        $order = $address->order;

        $commodity = factory(\App\Commodity::class)->create([
            'weight' => 2450
        ]);

        $orderItem = new \App\OrderItem();
        $orderItem->commodity_id = $commodity->id;
        $orderItem->count = 1;

        $order->items()->save($orderItem);
        $order->shipping_channel_key = 'UPS_Grd';
        $order->save();

        $order = \App\OutboundOrder::find($order->id);
        $this->assertEquals(48.29 , $order->getShippingPrice());
    }

    public function testUpsGroundPrice2()
    {
        $address = factory(\App\OrderAddress::class)->create([
            'postal_code' => '789666'
        ]);

        $order = $address->order;

        $commodity = factory(\App\Commodity::class)->create([
            'weight' => 2450
        ]);

        $orderItem = new \App\OrderItem();
        $orderItem->commodity_id = $commodity->id;
        $orderItem->count = 1;

        $order->items()->save($orderItem);
        $order->shipping_channel_key = 'UPS_Grd';
        $order->save();

        $order = \App\OutboundOrder::find($order->id);
        $this->assertEquals(13.87 , $order->getShippingPrice());
    }

    public function testDHL_EXP_PlusPrice()
    {
        $address = factory(\App\OrderAddress::class)->create([
            'postal_code' => '911'
        ]);

        $order = $address->order;

        $commodity = factory(\App\Commodity::class)->create([
            'weight' => 2450
        ]);

        $orderItem = new \App\OrderItem();
        $orderItem->commodity_id = $commodity->id;
        $orderItem->count = 1;

        $order->items()->save($orderItem);
        $order->shipping_channel_key = 'DHL_EC_Expedited_PLUS';
        $order->save();

        $order = \App\OutboundOrder::find($order->id);
        $this->assertEquals(14.45, $order->getShippingPrice());
    }


    public function testCalcPrice() {
        $address = factory(\App\OrderAddress::class)->create([
            'postal_code' => '911'
        ]);

        $order = $address->order;

        $commodity = factory(\App\Commodity::class)->create([
            'weight' => 245
        ]);

        $orderItem = new \App\OrderItem();
        $orderItem->commodity_id = $commodity->id;
        $orderItem->count = 10;

        $order->items()->save($orderItem);

        $length = 10;
        $width = 12.5;
        $height = 1;

        $order->actual_length = $length;
        $order->actual_width = $width;
        $order->actual_height = $height;
        $order->save();

        $order = \App\OutboundOrder::find($order->id);
        $this->assertEquals(20.44, $order->getShippingPrice());
        $this->assertEquals($length * $width * $height, $order->calcVolume());

        $orderVolumeWeight =  round($length * $width * $height / 5000, 1);
        $this->assertEquals($orderVolumeWeight, $order->getVolumeWeight(5000));
    }

    public function testCalcDHL_GM_PARCEL_PRIORITY()
    {
        $address = factory(\App\OrderAddress::class)->create([
            'country' => 'CN',
        ]);

        $order = $address->order;

        $commodity = factory(\App\Commodity::class)->create([
            'weight' => 1000
        ]);

        $orderItem = new \App\OrderItem();
        $orderItem->commodity_id = $commodity->id;
        $orderItem->count = 1;

        $order->items()->save($orderItem);
        $order->shipping_channel_key = 'DHL_GM_Parcel_Priority';
        $order->save();

        $order = \App\OutboundOrder::find($order->id);
        $this->assertEquals(21.97, $order->getShippingPrice());
    }

    public function testCalcInternationalPrice()
    {
        $address = factory(\App\OrderAddress::class)->create([
            'country' => 'CN'
        ]);

        $order = $address->order;

        $commodity = factory(\App\Commodity::class)->create([
            'weight' => 1000
        ]);

        $orderItem = new \App\OrderItem();
        $orderItem->commodity_id = $commodity->id;
        $orderItem->count = 1;

        $order->items()->save($orderItem);
        $order->shipping_channel_key = 'DHL_GM_PACKET_PLUS';
        $order->save();

        $order = \App\OutboundOrder::find($order->id);
        $this->assertEquals(14.79, $order->getShippingPrice());
    }

    public function testCalcInternational2Price()
    {
        $address = factory(\App\OrderAddress::class)->create([
            'country' => 'CN'
        ]);

        $order = $address->order;

        $commodity = factory(\App\Commodity::class)->create([
            'weight' => 1000
        ]);

        $orderItem = new \App\OrderItem();
        $orderItem->commodity_id = $commodity->id;
        $orderItem->count = 1;

        $order->items()->save($orderItem);
        $order->shipping_channel_key = 'DHL_GM_Packet_Priority';
        $order->save();

        $order = \App\OutboundOrder::find($order->id);
        $this->assertEquals(10.68, $order->getShippingPrice());
    }
}
