<?php

namespace Tests\Feature\Service\Logistics;

use App\Commodity;
use App\DimensionConverter;
use App\OrderItem;
use App\OutboundOrder;
use App\User;
use App\WeightConverter;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\FeatureTestCase;

class OsmTest extends FeatureTestCase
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
     * 测试 osm 渠道，重量单位应当是 lb
     */
    public function testPackageWeightUnit()
    {
        // 创建商品
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);

        // 创建商品
        $order = factory(OutboundOrder::class)->create([
            'user_id' => $this->user->id,
            'state' => 'draft',
            'shipping_channel_key' => 'ZIPTO_EXP', // 该渠道是走的 osm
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
        $api = $order->getChannelApi();
        $packageWeight = $this->invokePrivateMethod($api, 'getPackageWeight');

        $this->assertEquals('lb', $packageWeight['units']);
        $channel = $order->getShippingChannel();
        $weightInLb = $channel->setFromWeightAndUnit($commodity->weight * 0.9, 'g')->getWeightInUnit('lb');
        $this->assertEquals($weightInLb, $packageWeight['value']);
    }

    public function testGetPackageDimensions()
    {
        // 创建商品
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);

        // 创建订单
        $order = factory(OutboundOrder::class)->create([
            'user_id' => $this->user->id,
            'state' => 'draft',
            'shipping_channel_key' => 'ZIPTO_EXP',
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
        $api = $order->getChannelApi();
        $packageDimensions = $this->invokePrivateMethod($api, 'getPackageDimensions');

        $this->assertEquals('in', $packageDimensions['units']);
        $lengthIn = (new DimensionConverter($commodity->length, 'cm'))->getDimensionInUnit('in');
        $this->assertEquals($lengthIn, $packageDimensions['length']);
    }

    /**
     * 测试 osm 渠道 ZIPTO_EXP 和 ZIPTO_EXP_PLUS 产品分类为 纯电池时 标记危险品
     */
    public function testGetMetaHazarous()
    {
        // 创建商品
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
            'category_id' => 19, // 纯电池
        ]);

        // 创建商品
        $order = factory(OutboundOrder::class)->create([
            'user_id' => $this->user->id,
            'state' => 'draft',
            'shipping_channel_key' => collect(['ZIPTO_EXP', 'ZIPTO_EXP_PLUS'])->random(),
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
        $api = $order->getChannelApi();
        $meta = $api->getMeta();

        $this->assertEquals(1, $meta['default']['hazardous']);
        $this->assertEquals(816, $meta['default']['hazardousExtraServiceCode']);
    }

    /**
     * 测试OSM 非指定 分类 不标记危险品
     */
    public function testGetMetaNotHazarousWhenCategory()
    {
        // 创建商品
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
            'category_id' => 18,
        ]);

        // 创建商品
        $order = factory(OutboundOrder::class)->create([
            'user_id' => $this->user->id,
            'state' => 'draft',
            'shipping_channel_key' => collect(['ZIPTO_EXP', 'ZIPTO_EXP_PLUS'])->random(), // 该渠道是走的 osm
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
        $api = $order->getChannelApi();
        $meta = $api->getMeta();

        $this->assertEquals(0, $meta['default']['hazardous']);
        $this->assertNotContains('hazardousExtraServiceCode', $meta['default']);
    }

    /**
     * 测试OSM非指定渠道不标记危险品
     */
    public function testGetMetaNotHazarousWhenShippingChannelKey()
    {
        // 创建商品
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
            'category_id' => 19,
        ]);

        // 创建商品
        $order = factory(OutboundOrder::class)->create([
            'user_id' => $this->user->id,
            'state' => 'draft',
            'shipping_channel_key' => 'ZIPTO_EXP_PLUS_SP', // 该渠道是走的 osm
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
        $api = $order->getChannelApi();
        $meta = $api->getMeta();

        $this->assertEquals(0, $meta['default']['hazardous']);
        $this->assertNotContains('hazardousExtraServiceCode', $meta['default']);
    }
}
