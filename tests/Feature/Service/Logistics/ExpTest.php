<?php

namespace Tests\Feature\Service\Logistics;

use App\BulkCommodity;
use App\Commodity;
use App\OrderItem;
use App\OutboundOrder;
use App\User;
use App\WeightConverter;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\FeatureTestCase;

class ExpTest extends FeatureTestCase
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
     * 测试渠道限制重量单位为g
     */
    public function testWeightLimitUnitIsG()
    {
        $orderData = [
            'warehouse_id' => 1,
            'label_image_url' => '',
            'user_id' => $this->user->id,
            'state' => 'draft',
        ];
        // 创建 ZIPTO_USPS 渠道订单 ；
        // 该渠道重量限制为：'weight_limit' => '28.349-1995.806',
        $order = factory(OutboundOrder::class)->create(array_merge($orderData, [
            'shipping_channel_key' => 'ZIPTO_USPS',
        ]));
        $channel = $order->getShippingChannel();
        $order->actual_weight = 2200;
        $result = $channel->weightAvailable($order->weight);
        $this->assertEquals('SUCCESS', $result['state']);
        $order->actual_weight = 2300;
        $result = $channel->weightAvailable($order->weight);
        $this->assertEquals('ERROR', $result['state']);
    }
    /**
     * 测试尺寸限制单位为 cm
     */
    public function testDimensionLimitUnitIsCm()
    {
        $orderData = [
            'warehouse_id' => 1,
            'label_image_url' => '',
            'user_id' => $this->user->id,
            'state' => 'draft',
        ];
        // 创建 ZIPTO_EXP_PLUS_SP 渠道订单 ；
        // 'dimension_equation' => 'L+2(W+H)',
        //  'dimension_limit' => '<533.4',
        //  'length_limit' => '<152.4',
        $order = factory(OutboundOrder::class)->create(array_merge($orderData, [
            'shipping_channel_key' => 'ZIPTO_EXP_PLUS_SP',
        ]));

        $channel = $order->getShippingChannel();
        $order->actual_length = 150;
        $this->assertEquals(
            'SUCCESS',
            $channel->lengthAvailable($order->length)['state']
        );

        $order->actual_length = 153;
        $this->assertEquals(
            'ERROR',
            $channel->lengthAvailable($order->length)['state']
        );

        $order->actual_width = 100;
        $order->actual_height = 50;
        $this->assertEquals(
            'SUCCESS',
            $channel->dimensionAvailable($order->length, $order->width, $order->height)['state']
        );

        $order->actual_height = 100;
        $this->assertEquals(
            'ERROR',
            $channel->dimensionAvailable($order->length, $order->width, $order->height)['state']
        );


        // 创建 ZIPTO_USPS 渠道订单 ；
        // 'dimension_equation' => 'L+2(W+H)',
        // 'dimension_limit' => '<274.32',
        $order = factory(OutboundOrder::class)->create(array_merge($orderData, [
            'shipping_channel_key' => 'ZIPTO_USPS',
        ]));

        $channel = $order->getShippingChannel();
        $order->actual_length = 50;
        $order->actual_width = 50;
        $order->actual_height = 50;
        $this->assertEquals(
            'SUCCESS',
            $channel->dimensionAvailable($order->length, $order->width, $order->height)['state']
        );

        $order->actual_length = 100;
        $this->assertEquals(
            'ERROR',
            $channel->dimensionAvailable($order->length, $order->width, $order->height)['state']
        );
    }
}
