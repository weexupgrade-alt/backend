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

class UspsTest extends FeatureTestCase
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

    public function testWeightLimitUnitIsG()
    {
        $orderData = [
            'warehouse_id' => 1,
            'label_image_url' => '',
            'user_id' => $this->user->id,
            'state' => 'draft',
        ];
        // 创建 USPS_FC_PACKAGE 渠道订单 ；
        // 该渠道重量限制为：'weight_limit' => '0-453.308',
        $order = factory(OutboundOrder::class)->create(array_merge($orderData, [
            'shipping_channel_key' => 'USPS_FC_PACKAGE',
        ]));
        $order->actual_weight = 100;
        $channel = $order->getShippingChannel();
        $result = $channel->weightAvailable($order->weight);
        $this->assertEquals('SUCCESS', $result['state']);
        $order->actual_weight = 500;
        $channel = $order->getShippingChannel();
        $result = $channel->weightAvailable($order->weight);
        $this->assertEquals('ERROR', $result['state']);

        // 创建 USPS_PM_FR_LB 渠道订单 ；
        // 该渠道重量限制为：'weight_limit' => '0-31751.465',
        $order = factory(OutboundOrder::class)->create(array_merge($orderData, [
            'shipping_channel_key' => 'USPS_PM_FR_LB',
        ]));
        $order->actual_weight = 31000;
        $channel = $order->getShippingChannel();
        $result = $channel->weightAvailable($order->weight);
        $this->assertEquals('SUCCESS', $result['state']);
        $order->actual_weight = 32000;
        $channel = $order->getShippingChannel();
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
        // 创建 USPS_PM 渠道订单 ；
        // 'dimension_equation' => 'L+2(W+H)',
        // 'dimension_limit' => '<274.32',
        $order = factory(OutboundOrder::class)->create(array_merge($orderData, [
            'shipping_channel_key' => 'USPS_PM',
        ]));
        $order->actual_length = 50;
        $order->actual_width = 50;
        $order->actual_height = 50;
        $channel = $order->getShippingChannel();
        $this->assertEquals(
            'SUCCESS',  // 算起来为250，可以满足条件
            $channel->dimensionAvailable($order->length, $order->width, $order->height)['state']
        );

        $order->actual_length = 80;
        $this->assertEquals(
            'ERROR', // 算起来为280，不满足条件
            $channel->dimensionAvailable($order->length, $order->width, $order->height)['state']
        );
    }
}
