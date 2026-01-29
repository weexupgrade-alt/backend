<?php

namespace Tests\Feature\Service\Logistics;

use App\Commodity;
use App\OrderAddress;
use App\OrderItem;
use App\OutboundOrder;
use App\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\old\FeatureTestCase;

// @codingStandardsIgnoreStart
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

    private function createDHLOrder($shippingChannelKey, $weight, $country, $postalCode = null)
    {
        $orderData = [
            'warehouse_id' => 1,
            'label_image_url' => '',
            'user_id' => $this->user->id,
            'state' => 'draft',
        ];
        $order = factory(OutboundOrder::class)->create(array_merge($orderData, [
            'shipping_channel_key' => $shippingChannelKey,
        ]));
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
            'weight' => $weight,
            'length' => 10,
            'width' => 10,
            'height' => 10,
        ]);
        factory(OrderItem::class)->create([
            'orderable_id' => $order['id'],
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodity['id'],
            'count' => 1,
        ]);
        factory(OrderAddress::class)->create([
            'orderable_type' => OutboundOrder::class,
            'orderable_id' => $order->id,
            'country' => $country,
            'postal_code' => $postalCode ?: '123456',
        ]);
        return $order;
    }

    /**
     * DHL_PARCEL_INT_STANDARD_PLY
     */
    public function testDHLParcelIntStardardPlyPrice()
    {
        $order = $this->createDHLOrder('DHL_PARCEL_INT_STANDARD_PLY', 1, "CN");
        $prices = $order->getChargeManager()->chargeItemsAtOnceParallel();
        foreach ($prices as $item) {
            if ($item->name() == '运费') {
                // CN , weight: 1g , price 应该 9.05
                $this->assertEquals(9.05, $item->base());
            }
        }
    }

    public function testDHLParcelInternationalStandardPrice()
    {
        $order = $this->createDHLOrder('DHL_PACKET_INT_PKY', 230, "AO");
        $prices = $order->getChargeManager()->chargeItemsAtOnceParallel();
        foreach ($prices as $item) {
            if ($item->name() == '运费') {
                // AO , weight: 230g , price 应该 10.34
                $this->assertEquals(10.34, $item->base());
            }
        }
    }

    /**
     * 测试一般情况下的 DHL_PARCEL_INT_DIRECT_PLT 渠道价格
     * 也就是直接 国家 对应到价格表
     */
    public function testDHLParcelIntDirectPltNormalPrice()
    {
        $order = $this->createDHLOrder('DHL_PARCEL_INT_DIRECT_PLT', 30, "AU");
        $prices = $order->getChargeManager()->chargeItemsAtOnceParallel();
        foreach ($prices as $item) {
            if ($item->name() == '运费') {
                // AO , weight: 30g , price 应该 9.50
                $this->assertEquals(9.50, $item->base());
            }
        }
    }

    /**
     * 测试 getPackageId saveOrder 参数是否生效
     * 也就是直接 国家 对应到价格表
     */
    public function testDHLGetPackageIdSuccess()
    {
        $order = $this->createDHLOrder('DHL_PARCEL_INT_DIRECT_PLT', 30, "AU");
        $api = $order->getChannelApi();

        $res = $this->invokePrivateMethod($api, 'getPackageId', [false]);
        $this->assertNotNull($res);
        $this->assertNull($order->refresh()->dhl_packing_is_closeout);

        $res = $this->invokePrivateMethod($api, 'getPackageId');
        $this->assertNotNull($res);
        $this->assertNotNull($order->refresh()->dhl_packing_request_id);
        $this->assertFalse($order->refresh()->dhl_packing_is_closeout);
    }

    /**
     * 测试CA情况下的 DHL_PARCEL_INT_DIRECT_PLT 渠道价格
     * 如果是CA 还需要通过 postal_code 进一步确定分区
     */
    public function testDHLParcelIntDirectPltCaPrice()
    {
        $order = $this->createDHLOrder('DHL_PARCEL_INT_DIRECT_PLT', 30, "CA", 'L4SL4S');
        $prices = $order->getChargeManager()->chargeItemsAtOnceParallel();
        foreach ($prices as $item) {
            if ($item->name() == '运费') {
                // CA L4S ,应该分区为 CA-1 , weight: 30g， 应该为 8.21
                $this->assertEquals(8.21, $item->base());
            }
        }

        $order = $this->createDHLOrder('DHL_PARCEL_INT_DIRECT_PLT', 30, "CA", 'V3MV3M');
        $prices = $order->getChargeManager()->chargeItemsAtOnceParallel();
        foreach ($prices as $item) {
            if ($item->name() == '运费') {
                // CA V3M ,应该分区为 CA-2 , weight: 30g， 应该为 9.2
                $this->assertEquals(9.2, $item->base());
            }
        }

        $order = $this->createDHLOrder('DHL_PARCEL_INT_DIRECT_PLT', 30, "CA", 'G6ZG6Z');
        $prices = $order->getChargeManager()->chargeItemsAtOnceParallel();
        foreach ($prices as $item) {
            if ($item->name() == '运费') {
                // CA G6Z ,应该分区为 CA-3 , weight: 30g， 应该为 11.83
                $this->assertEquals(11.83, $item->base());
            }
        }

        $order = $this->createDHLOrder('DHL_PARCEL_INT_DIRECT_PLT', 30, "CA", 'A0NA0N');
        $prices = $order->getChargeManager()->chargeItemsAtOnceParallel();
        foreach ($prices as $item) {
            if ($item->name() == '运费') {
                // CA A0N ,应该分区为 CA-4 , weight: 30g， 应该为 13.74
                $this->assertEquals(13.74, $item->base());
            }
        }

        // 测试一个无法匹配到分区的邮编， 应该无法计算价格
        $order = $this->createDHLOrder('DHL_PARCEL_INT_DIRECT_PLT', 30, "CA", 'VVVVVV');
        $this->expectExceptionMessage('找不到订单的运输区域');
        $prices = $order->getChargeManager()->chargeItemsAtOnceParallel();
    }
}
// @codingStandardsIgnoreEnd
