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

class DHLTest extends FeatureTestCase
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
     * 测试渠道已删除
     */
    // public function testWeightLimitUnitIsG()
    // {
    //     $orderData = [
    //         'warehouse_id' => 1,
    //         'label_image_url' => '',
    //         'user_id' => $this->user->id,
    //         'state' => 'draft',
    //     ];
    //     // 创建 DHL_GM_PACKET_PLUS 渠道订单 ；
    //     // 该渠道重量限制为：'weight_limit' => '28.349-1995.806',
    //     $order = factory(OutboundOrder::class)->create(array_merge($orderData, [
    //         'shipping_channel_key' => 'DHL_GM_PACKET_PLUS',
    //     ]));
    //     $channel = $order->getShippingChannel();
    //     $order->actual_weight = 100;
    //     $result = $channel->weightAvailable($order->weight);
    //     $this->assertEquals('SUCCESS', $result['state']);

    //     $order->actual_weight = 2000;
    //     $result = $channel->weightAvailable($order->weight);
    //     $this->assertEquals('ERROR', $result['state']);

    //     // 测试 DHL_GM_Parcel_Priority 渠道的订单, 该渠道重量限制为：'weight_limit' => '0-19958.064',
    //     $order = factory(OutboundOrder::class)->create(array_merge($orderData, [
    //         'shipping_channel_key' => 'DHL_GM_Parcel_Priority',
    //     ]));
    //     $order->actual_weight = 3000;
    //     $channel = $order->getShippingChannel();
    //     $result = $channel->weightAvailable($order->weight);
    //     $this->assertEquals('SUCCESS', $result['state']);

    //     $order->actual_weight = 30000;
    //     $channel = $order->getShippingChannel();
    //     $result = $channel->weightAvailable($order->weight);
    //     $this->assertEquals('ERROR', $result['state']);

    //     // 测试 DHL_GM_Packet_Priority 渠道的订单, 该渠道重量限制为：'weight_limit' => '0-1995.806',
    //     $order = factory(OutboundOrder::class)->create(array_merge($orderData, [
    //         'shipping_channel_key' => 'DHL_GM_Packet_Priority',
    //     ]));
    //     $order->actual_weight = 1000;
    //     $channel = $order->getShippingChannel();
    //     $result = $channel->weightAvailable($order->weight);
    //     $this->assertEquals('SUCCESS', $result['state']);

    //     $order->actual_weight = 2000;
    //     $channel = $order->getShippingChannel();
    //     $result = $channel->weightAvailable($order->weight);
    //     $this->assertEquals('ERROR', $result['state']);
    // }

    /**
     * 测试尺寸限制单位为 cm
     * 测试渠道已删除
     */
    // public function testDimensionLimitUnitIsCm()
    // {
    //     $orderData = [
    //         'warehouse_id' => 1,
    //         'label_image_url' => '',
    //         'user_id' => $this->user->id,
    //         'state' => 'draft',
    //     ];
    //     // 创建 DHL_GM_PACKET_PLUS 渠道订单 ；
    //     // 该渠道尺寸限制为：'dimension_limit' => '<89.916', 'dimension_equation' => 'L+W+H',
    //     // 'length_limit' => '<59.944',
    //     $order = factory(OutboundOrder::class)->create(array_merge($orderData, [
    //         'shipping_channel_key' => 'DHL_GM_PACKET_PLUS',
    //     ]));
    //     $order->actual_length = 50;
    //     $channel = $order->getShippingChannel();
    //     $this->assertEquals('SUCCESS', $channel->lengthAvailable($order->length)['state']);
    //     $order->actual_length = 60;
    //     $channel = $order->getShippingChannel();
    //     $this->assertEquals('ERROR', $channel->lengthAvailable($order->length)['state']);

    //     //测试总尺寸不超过 89.916
    //     $order->actual_width = 10;
    //     $order->actual_height = 10;
    //     $this->assertEquals(
    //         'SUCCESS',
    //         $channel->dimensionAvailable($order->length, $order->width, $order->height)['state']
    //     );
    //     $order->actual_width = 20;
    //     $order->actual_height = 10;
    //     $this->assertEquals(
    //         'ERROR',
    //         $channel->dimensionAvailable($order->length, $order->width, $order->height)['state']
    //     );

    //     // DHL_GM_Parcel_Priority , 限制为：'length_limit' => '<106.68',
    //     // 'dimension_equation' => 'L+2(W+H)',
    //     // 'dimension_limit' => '<200.66',
    //     $order = factory(OutboundOrder::class)->create(array_merge($orderData, [
    //         'shipping_channel_key' => 'DHL_GM_Parcel_Priority',
    //     ]));
    //     $channel = $order->getShippingChannel();
    //     $order->actual_length = 100;
    //     $this->assertEquals('SUCCESS', $channel->lengthAvailable($order->length)['state']);
    //     $order->actual_length = 107;
    //     $this->assertEquals('ERROR', $channel->lengthAvailable($order->length)['state']);

    //     $order->actual_width = 20;
    //     $order->actual_height = 20;
    //     $this->assertEquals('SUCCESS', $channel->dimensionAvailable($order->length, $order->width, $order->height)['state']);
    //     $order->actual_length = 160;
    //     $this->assertEquals('ERROR', $channel->dimensionAvailable($order->length, $order->width, $order->height)['state']);

    //     // DHL_GM_Packet_Priority , 限制为：'length_limit' => '<59.944',
    //     // 'dimension_equation' => 'L+W+H',
    //     // 'dimension_limit' => '<89.916',
    //     $order = factory(OutboundOrder::class)->create(array_merge($orderData, [
    //         'shipping_channel_key' => 'DHL_GM_Packet_Priority',
    //     ]));
    //     $channel = $order->getShippingChannel();
    //     $order->actual_length = 50;
    //     $this->assertEquals('SUCCESS', $channel->lengthAvailable($order->length)['state']);
    //     $order->actual_length = 60;
    //     $this->assertEquals('ERROR', $channel->lengthAvailable($order->length)['state']);

    //     $order->actual_width = 10;
    //     $order->actual_height = 10;
    //     $this->assertEquals('SUCCESS', $channel->dimensionAvailable($order->length, $order->width, $order->height)['state']);
    //     $order->actual_width = 20;
    //     $this->assertEquals('ERROR', $channel->dimensionAvailable($order->length, $order->width, $order->height)['state']);
    // }
}
