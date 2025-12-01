<?php

namespace Tests\Feature\Models;

use App\Commodity;
use App\OrderItem;
use App\OutboundOrder;
use App\ShippingChannel;
use App\User;
use App\Warehouse;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\old\FeatureTestCase;

class ShippingChannelTest extends FeatureTestCase
{
    use DatabaseTransactions;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);

        $user = User::query()->first();
        $this->user = $user;
    }

    /**
     * 测试 overLongWeight 方法
     */
    public function testShippingChannelOverLongWeight()
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
            'length' => 244,
        ]);
        $order = factory(OutboundOrder::class)->create([
            'user_id' => $this->user->id,
            'state' => 'draft',
            'shipping_channel_key' => 'UPS_GRD',
            'warehouse_id' => 1,
            'label_image_url' => ''
        ]);

        // 创建记录商品数据的表的信息
        factory(OrderItem::class)->create([
            'orderable_id' => $order['id'],
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodity['id'],
            'count' => 1,
        ]);
        $channel = $order->getShippingChannel();
        $overLongWeight = $channel->overLongWeight($order, 'g');
        // 此时商品的长度为244，所以应返回 over_long_weight 为 40500g
        $this->assertEquals(40500, $overLongWeight);
    }


    /**
     * 测试 available 方法
     */
    public function testAvailable()
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
            'weight' => 23600, //这个重量应当收取超重附加费
            'length' => 100,
            'width' => 1,
            'height' => 1,
        ]);

        // 用 ZIPTO_EXP_PLUS 这个渠道来测试 available 函数
        $order = factory(OutboundOrder::class)->create([
            'user_id' => $this->user->id,
            'state' => 'draft',
            'shipping_channel_key' => 'ZIPTO_EXP_PLUS',
            'warehouse_id' => factory(Warehouse::class)->create([
                'currency' => "USD"
            ]),
            'label_image_url' => ''
        ]);
        // 创建记录商品数据的表的信息
        factory(OrderItem::class)->create([
            'orderable_id' => $order['id'],
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodity['id'],
            'count' => 1,
        ]);
        $channel = $order->getShippingChannel();
        $error = $channel->available($order->weight, $order->length, $order->width, $order->height);
        // 重量和最长边限制都应当通不过
        $this->assertEquals(count($error), 2);
        // @codingStandardsIgnoreLine
        $this->assertEquals($error[0]['attribute'], '重量限制');
        // @codingStandardsIgnoreLine
        $this->assertEquals($error[1]['attribute'], '最长边限制');
    }

    /**
     * 测试所有渠道转换 Json 格式
     */
    public function testGetJsonFormat()
    {
        $channels = ShippingChannel::all();
        foreach ($channels as $channel) {
            $data = $channel->getDataJson();
            $this->assertArrayHasKey('name', $data);
            $this->assertArrayHasKey('price', $data);
            $this->assertArrayHasKey('use_remote_zone', $data);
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
            $this->assertArrayHasKey('default_remote_zone', $data);
            $this->assertArrayHasKey('residential_extra_price', $data);
            $this->assertArrayHasKey('over_long_rule', $data);
            $this->assertArrayHasKey('over_long_price', $data);
            $this->assertArrayHasKey('over_weight_rule', $data);
            $this->assertArrayHasKey('over_weight_price', $data);
            $this->assertArrayHasKey('over_large_rule', $data);
            $this->assertArrayHasKey('over_large_price', $data);
        }
    }

    public function testGetJsonFormatExtraPrice()
    {
        // 包含特殊计费
        $channelArray = ['ZIPTO_HD_LTL'];
        foreach ($channelArray as $channelKey) {
            $channel = ShippingChannel::get($channelKey, 80000, 1, true);
            $data = $channel->getDataJson();
            $this->assertNotEmpty($data['use_price_unit']);
            $this->assertNotEmpty($data['lowest_price']);
            $this->assertNotEmpty($data['charge_packing']);
            $this->assertNotEmpty($data['charge_service']);
        }
        // 包含超长、超重、超大计费
        $channelArray = ['FedEx_GRD','FedEx_GRD_LARGE','UPS_2_DAY_AIR','UPS_GRD','UPS_CAD_GRD'];
        foreach ($channelArray as $channelKey) {
            $channel = ShippingChannel::get($channelKey, 80000, 1, true);
            $data = $channel->getDataJson();
            $this->assertNotEmpty($data['over_long_rule']);
            $this->assertNotEmpty($data['over_weight_rule']);
            $this->assertNotEmpty($data['over_large_rule']);
            $this->assertNotEmpty($data['over_long_price']);
            $this->assertNotEmpty($data['over_weight_price']);
            $this->assertNotEmpty($data['over_large_price']);
        }
        // 只包含超长、超大计费
        $channelArray = ['UNIUNI'];
        foreach ($channelArray as $channelKey) {
            $channel = ShippingChannel::get($channelKey, 80000, 1, true);
            $data = $channel->getDataJson();
            $this->assertNotEmpty($data['over_long_rule']);
            $this->assertEmpty($data['over_weight_rule']);
            $this->assertNotEmpty($data['over_large_rule']);
            $this->assertNotEmpty($data['over_long_price']);
            $this->assertEmpty($data['over_weight_price']);
            $this->assertNotEmpty($data['over_large_price']);
            $this->assertNotEmpty($data['over_large_overlay_charge']);
            $this->assertNotEmpty($data['over_long_overlay_charge']);
        }
        // 只包含超长计费
        $channelArray = ['UPS_Mail_Innovations_Return','POST_CAD'];
        foreach ($channelArray as $channelKey) {
            $channel = ShippingChannel::get($channelKey, 80000, 1, true);
            $data = $channel->getDataJson();
            $this->assertNotEmpty($data['over_long_rule']);
            $this->assertEmpty($data['over_weight_rule']);
            $this->assertEmpty($data['over_large_rule']);
            $this->assertNotEmpty($data['over_long_price']);
            $this->assertEmpty($data['over_weight_price']);
            $this->assertEmpty($data['over_large_price']);
        }
    }
}
