<?php

namespace Tests\Feature\Service\Logistics;

use App;
use App\BulkCommodity;
use App\BulkOutboundOrder;
use App\BulkOutboundOrderDelivery;
use App\BulkOutboundOrderDeliveryBox;
use App\BulkOutboundOrderDeliveryBoxItem;
use App\BulkOutboundOrderDeliveryBoxShippingAdapter;
use App\Commodity;
use App\OrderItem;
use App\OutboundOrder;
use App\ReturnOrder;
use App\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\FeatureTestCase;

class LogisticsServiceTest extends FeatureTestCase
{
    use DatabaseTransactions;
    use WithFaker;

    private $config_files = [
        'channel_ca_post',
        'channel_ca_ups',
        'channel_us_asendia',
        'channel_us_dhl',
        'channel_us_exp',
        'channel_us_fedex',
        'channel_us_osm',
        'channel_us_ups',
        'channel_us_usps',
    ];

    private $channelKeys = [];

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);

        $user = User::query()->first();
        $this->user = $user;

        foreach ($this->config_files as $config) {
            foreach (config("shipping." . $config) as $channelKey => $channel) {
                if (isset($channel['disabled']) && $channel['disabled']) {
                    continue; // 被禁用的渠道跳过
                }
                //如果配置为void则跳出
                if ($channel['api'] == 'void') {
                    continue;
                }
                $this->channelKeys[] = $channelKey;
            }
        }
    }


    /**
     * 测试退件订单 label 请求时，传递的重量
     */
    public function testReturnOrderLabelRequestPackageWeight()
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);

        $order = factory(ReturnOrder::class)->create([
            'user_id' => $this->user->id,
            'state' => 'draft',
            'shipping_channel_key' => $this->faker->randomElement($this->channelKeys), // 随机一个渠道
            'warehouse_id' => 1,
        ]);
        factory(OrderItem::class)->create([
            'orderable_id' => $order['id'],
            'orderable_type' => ReturnOrder::class,
            'commodity_id' => $commodity['id'],
            'count' => 1,
        ]);
        $api = $order->getChannelApi();
        $reflectionClass = new \ReflectionClass($api);
        $reflectionMethod = $reflectionClass->getMethod('getPackageWeight');
        $reflectionMethod->setAccessible(true); // 设置方法可访问
        $result = $reflectionMethod->invoke($api);

        $labelWeight = $commodity->weight * 0.9;
        $this->assertEquals((new App\WeightConverter($labelWeight, 'g'))
            ->getWeightInUnit($result['units']), $result['value']);
        $this->assertEquals($order->refresh()->extend_info['label_weight'], $labelWeight);
    }

    /**
     * 测试小包订单获得label时 传递的重量
     */
    public function testOutboundOrderLabelRequestPackageWeight()
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);

        $order = factory(OutboundOrder::class)->create([
            'user_id' => $this->user->id,
            'state' => 'draft',
            'shipping_channel_key' => $this->faker->randomElement($this->channelKeys), // 随机一个渠道
            'warehouse_id' => 1,
        ]);
        factory(OrderItem::class)->create([
            'orderable_id' => $order['id'],
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodity['id'],
            'count' => 1,
        ]);
        $api = $order->getChannelApi();
        $reflectionClass = new \ReflectionClass($api);
        $reflectionMethod = $reflectionClass->getMethod('getPackageWeight');
        $reflectionMethod->setAccessible(true); // 设置方法可访问
        $result = $reflectionMethod->invoke($api);

        $labelWeight = $commodity->weight * 0.9;
        $this->assertEquals((new App\WeightConverter($labelWeight, 'g'))
            ->getWeightInUnit($result['units']), $result['value']);
        $this->assertEquals($order->refresh()->meta['label_weight'], $labelWeight);
    }


    public function testBulkOutboundOrderLabelRequestPackageWeight()
    {
        $order = factory(BulkOutboundOrder::class)->create([
            'user_id' => $this->user->id,
            'warehouse_id' => 1
        ]);
        $delivery = factory(BulkOutboundOrderDelivery::class)->create([
            'order_id' => $order->id,
            'shipping_channel_key' => $this->faker->randomElement($this->channelKeys),
        ]);

        $box = factory(BulkOutboundOrderDeliveryBox::class)->create([
            'delivery_id' => $delivery->id,
        ]);
        $bulkCommodity = factory(BulkCommodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        factory(BulkOutboundOrderDeliveryBoxItem::class)->create([
            'box_id' => $box->id,
            'commodity_id' => $bulkCommodity->id,
            'count' => 1,
        ]);

        $order = new BulkOutboundOrderDeliveryBoxShippingAdapter($box, $delivery->getShippingChannel());


        $api = $delivery->getChannelApi($delivery->getShippingChannel(), $order);

        $reflectionClass = new \ReflectionClass($api);
        $reflectionMethod = $reflectionClass->getMethod('getPackageWeight');
        $reflectionMethod->setAccessible(true); // 设置方法可访问
        $result = $reflectionMethod->invoke($api);

        $labelWeight = $bulkCommodity->weight * 0.9;
        $this->assertEquals((new App\WeightConverter($labelWeight, 'g'))
            ->getWeightInUnit($result['units']), $result['value']);
        $this->assertEquals($box->refresh()->meta['label_weight'], $labelWeight);
    }
}
