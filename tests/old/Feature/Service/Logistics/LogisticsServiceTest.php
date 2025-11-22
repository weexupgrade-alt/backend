<?php

namespace Tests\Feature\Service\Logistics;

use App\Commodity;
use App\OrderAddress;
use App\OrderItem;
use App\OutboundOrder;
use App\OutboundOrderDeliveryBox;
use App\OutboundOrderDeliveryBoxItem;
use App\ReturnOrder;
use App\ShippingChannel;
use App\TransferOrderDeliveryBoxShippingAdapter;
use App\User;
use App\Warehouse;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\old\FeatureTestCase;

class LogisticsServiceTest extends FeatureTestCase
{
    use DatabaseTransactions;
    use WithFaker;

    private $config_files = [
        'ca_post',
        'ca_ups',
        'us_asendia',
        'us_dhl',
        'us_exp',
        'us_fedex',
        'us_osm',
        'us_ups',
        'us_usps',
    ];

    private $channelKeys = [];

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);

        $user = User::query()->first();
        $this->user = $user;
        $shippingList = ShippingChannel::all();
        $channels = $shippingList->filter(function ($item) {
            return in_array(strtolower($item->class), $this->config_files);
        });
        foreach ($channels as $channel) {
            if ($channel->getAttribute('disabled') !== null && $channel->getAttribute('disabled')) {
                continue; // 被禁用的渠道跳过
            }
            //如果配置为void则跳出
            if ($channel->getAttribute('api') == 'void') {
                continue;
            }
            $this->channelKeys[] = $channel->getAttribute('key');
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
        $channel = $order->getShippingChannel();
        $this->assertEquals($channel->setFromWeightAndUnit($labelWeight, 'g')
            ->getWeightInUnit($result['units']), $result['value']);
        $this->assertEquals($order->refresh()->extend_info['label_weight'], $labelWeight);
    }

    /**
     * 测试一件代发 和 三方订单 获得label时 传递的重量
     */
    public function testOutboundOrderLabelRequestPackageWeightNotTransfer()
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);

        $order = factory(OutboundOrder::class)->create([
            'user_id' => $this->user->id,
            'state' => 'draft',
            'shipping_channel_key' => $this->faker->randomElement($this->channelKeys), // 随机一个渠道
            'warehouse_id' => 1,
            'order_type' => $this->faker->randomElement([OutboundOrder::TYPE_OUTBOUND_ORDER, OutboundOrder::TYPE_CUSTOMER_LABEL, OutboundOrder::TYPE_BILL_TO_THIRD]),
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
        if ($order->order_type == OutboundOrder::TYPE_BILL_TO_THIRD) {
            $labelWeight = $commodity->weight;
        }
        $channel = $order->getShippingChannel();
        $this->assertEquals($channel->setFromWeightAndUnit($labelWeight, 'g')
            ->getWeightInUnit($result['units']), $result['value']);
        $this->assertEquals($order->refresh()->meta['label_weight'], $labelWeight);
    }


    /**
     * 批量中转订单 label 请求时，传递的重量
     */
    public function testBulkOutboundOrderLabelRequestPackageWeightTypeTransfer()
    {
        $order = factory(OutboundOrder::class)->create([
            'user_id' => $this->user->id,
            'warehouse_id' => 1,
            'shipping_channel_key' => $this->faker->randomElement($this->channelKeys),
            'order_type' => OutboundOrder::TYPE_TRANSFER,
        ]);

        $box = factory(OutboundOrderDeliveryBox::class)->create([
             'order_id' => $order->id,
        ]);
        $bulkCommodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        factory(OutboundOrderDeliveryBoxItem::class)->create([
            'box_id' => $box->id,
            'commodity_id' => $bulkCommodity->id,
            'count' => 1,
        ]);

        $channel = $order->getShippingChannel();
        $boxOrder = new TransferOrderDeliveryBoxShippingAdapter($box, $channel);

        $api = $channel->getApiClassInstance($boxOrder);

        $reflectionClass = new \ReflectionClass($api);
        $reflectionMethod = $reflectionClass->getMethod('getPackageWeight');
        $reflectionMethod->setAccessible(true); // 设置方法可访问
        $result = $reflectionMethod->invoke($api);

        $labelWeight = $bulkCommodity->weight * 0.9;
        $this->assertEquals($channel->setFromWeightAndUnit($labelWeight, 'g')
            ->getWeightInUnit($result['units']), $result['value']);
        $this->assertEquals($box->refresh()->meta['label_weight'], $labelWeight);
    }

    /**
     * 测试获取label信息时，返回的数组是否包含必要的键
     * @test
     * @group Unit/Service/Logistics
     * @return void
     */
    public function testGetLabelInfoForMd5Success()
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
        $shipTo = factory(OrderAddress::class)->create([
            'orderable_id' => $order->id,
        ]);
        factory(OrderItem::class)->create([
            'orderable_id' => $order['id'],
            'orderable_type' => ReturnOrder::class,
            'commodity_id' => $commodity['id'],
            'count' => 1,
        ]);
        $api = $order->getChannelApi();

        $labelInfo = $api->getLabelInfoForMd5();
        $this->assertArrayHasKey('shipFrom', $labelInfo);
        $this->assertArrayHasKey('shipTo', $labelInfo);
        $this->assertArrayHasKey('package', $labelInfo);
        $this->assertArrayHasKey('payment', $labelInfo);
        $this->assertArrayNotHasKey('meta', $labelInfo);
        $this->assertArrayNotHasKey('labelMd5Suffix', $labelInfo);
    }
}
