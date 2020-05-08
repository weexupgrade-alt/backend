<?php

namespace Tests\Unit;

use App\ShippingChannel;
use Tests\TestCase;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Foundation\Testing\DatabaseTransactions;

class ShippingChannelTest extends TestCase
{
    use DatabaseMigrations;

    public function testWeightAvailable()
    {
        //USPS_FC_PACKAGE 限制重量 1-15.99oz
        $channel_key = 'USPS_FC_PACKAGE';
        $channel = ShippingChannel::get($channel_key);

        $result = $channel->weightAvailable(1000);
        $this->assertEquals('ERROR', $result['state']);
        $result = $channel->weightAvailable(10);
        $this->assertEquals('SUCCESS', $result['state']);
        $result = $channel->weightAvailable(20);
        $this->assertEquals('ERROR', $result['state']);
    }

    public function testDimensionAvailable()
    {
        //USPS_PM 限制尺寸 L+2(W+H) < 108
        $channel_key = 'USPS_PM';
        $channel = ShippingChannel::get($channel_key);

        $result = $channel->dimensionAvailable(10, 20,6);
        $this->assertEquals('SUCCESS', $result['state']);

        $result = $channel->dimensionAvailable(10, 2,2);
        $this->assertEquals('SUCCESS', $result['state']);

        $result = $channel->dimensionAvailable(0, 30,24);
        $this->assertEquals('ERROR', $result['state']);
    }

    public function testAvailable()
    {
        $channel_key = 'USPS_FC_PACKAGE';
        $channel = ShippingChannel::get($channel_key);

        $errors = $channel->available(2000, 200, 20, 10);
        $this->assertEquals(2, count($errors));
    }

    public function testCalcZone() {
        $address = factory(\App\OrderAddress::class)->create([
            'postal_code' => '911'
        ]);

        $channel = $address->order->getShippingChannel();
        $customPostalCode = $address->order->getCustomPostalCode();
        $customCountryCode = $address->order->getCustomCountryCode();

        $this->assertEquals(7, $channel->getShippingZone($customPostalCode, $customCountryCode));

        $address = factory(\App\OrderAddress::class)->create([
            'postal_code' => '005123'
        ]);

        $channel = $address->order->getShippingChannel();
        $customPostalCode = $address->order->getCustomPostalCode();
        $customCountryCode = $address->order->getCustomCountryCode();

        $this->assertEquals(5, $channel->getShippingZone($customPostalCode, $customCountryCode));

        $address = factory(\App\OrderAddress::class)->create([
            'postal_code' => '96901'
        ]);
        $channel = $address->order->getShippingChannel();
        $customPostalCode = $address->order->getCustomPostalCode();
        $customCountryCode = $address->order->getCustomCountryCode();

        $this->assertEquals(8, $channel->getShippingZone($customPostalCode, $customCountryCode));
    }
}
