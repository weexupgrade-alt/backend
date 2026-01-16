<?php

namespace Tests\Unit;

use App\ShippingChannel;
use Tests\TestCase;

class ShippingChannelTest extends TestCase
{
    /**
     * 测试不发货地区邮编严格匹配
     *
     * @return void
     */
    public function testIsBlockAreaWhenStrictMatch(): void
    {
        $originalBlockAreaConfig = config('shipping.block_area');

        try {
            config()->set('shipping.block_area', [
                'test_block_area' => ['00804'],
            ]);

            $shippingChannel = new ShippingChannel();
            $shippingChannel->applyConfig([
                'has_block_area' => true,
                'block_area_table' => 'test_block_area',
            ]);

            $this->assertFalse($shippingChannel->isBlockArea('804805028'));
            $this->assertFalse($shippingChannel->isBlockArea('804'));
            $this->assertTrue($shippingChannel->isBlockArea('00804'));
        } finally {
            config()->set('shipping.block_area', $originalBlockAreaConfig);
        }
    }

    /**
     * 测试所有渠道转换 Json 格式
     */
    public function testGetDataJsonSuccess()
    {
        $channels = ShippingChannel::all();
        foreach ($channels as $channel) {
            $data = $channel->getDataJson();
            $this->assertArrayHasKey('name', $data);
            $this->assertArrayHasKey('price', $data);
            $this->assertArrayHasKey('has_block_area', $data);
            $this->assertArrayHasKey('outbound_channel', $data);
            $this->assertArrayHasKey('return_channel', $data);
            $this->assertArrayHasKey('use_price_unit', $data);
            $this->assertArrayHasKey('lowest_price', $data);
            $this->assertArrayHasKey('calc_fuel_surcharge_separate', $data);
            $this->assertArrayHasKey('vol_weight_parameter', $data);
            $this->assertArrayHasKey('price_table_weight_unit', $data);
            $this->assertArrayHasKey('remote_extra_price', $data);
            $this->assertArrayHasKey('remote_extra_price_type', $data);
            $this->assertArrayHasKey('busy_season_time_slot', $data);
            $this->assertArrayHasKey('busy_season_price', $data);
            $this->assertArrayHasKey('sigcon_price', $data);
            $this->assertArrayHasKey('fuel_rate', $data);
            $this->assertArrayHasKey('charge_packing', $data);
            $this->assertArrayHasKey('charge_service', $data);
            $this->assertArrayHasKey('province_extra_price', $data);
            $this->assertArrayHasKey('residential_extra_time', $data);
            $this->assertArrayHasKey('zone_table', $data);
            $this->assertArrayHasKey('price_table', $data);
            $this->assertArrayHasKey('remote_extra_table', $data);
            $this->assertArrayHasKey('default_block_area', $data);
            $this->assertArrayHasKey('residential_extra_price', $data);
            $this->assertArrayHasKey('over_long_rule', $data);
            $this->assertArrayHasKey('over_long_price', $data);
            $this->assertArrayHasKey('over_weight_rule', $data);
            $this->assertArrayHasKey('over_weight_price', $data);
            $this->assertArrayHasKey('over_large_rule', $data);
            $this->assertArrayHasKey('over_large_price', $data);
        }
    }
}
