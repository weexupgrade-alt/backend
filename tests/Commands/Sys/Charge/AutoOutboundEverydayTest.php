<?php

namespace Commands\Sys\Charge;

use App\Commodity;
use App\OrderAddress;
use App\OrderItem;
use App\OutboundOrder;
use App\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use App\Console\Commands\Sys\Charge\AutoOutboundEveryday;
use Tests\FeatureTestCase;

class AutoOutboundEverydayTest extends FeatureTestCase
{
    use DatabaseTransactions;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $user = User::query()->first();
        $user->balance = 100;
        $user->credit = 100;
        $user->save();
        $this->user = $user;
        $this->mockUserPanel($user->getAttributes());
        $this->mockMessageServer();
    }

    /**
     * 测试正常情况
     */
    public function testHandle()
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        $order = factory(OutboundOrder::class)->create([
            'user_id' => $this->user->id,
            'state' => 'draft',
            'shipping_channel_key' => 'ZIPTO_EXP', // 该渠道是走的 osm
            'warehouse_id' => 1,
            'label_image_url' => '',
            'item_count' => 1,
            'created_at' => now(),
            'order_type' => OutboundOrder::TYPE_OUTBOUND_ORDER,
        ]);
        $order->changeState(OutboundOrder::STATE_SORTED);
        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id,
            'orderable_type' => OutboundOrder::class,
        ]);

        factory(OrderItem::class)->create([
            'orderable_id' => $order->id,
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodity->id,
            'count' => 1,
        ]);

        $command = new AutoOutboundEveryday();
        $command->query = [
            [
                'commodities' => [
                    [
                        'barCode' => $commodity->barCode,
                        'count' => 1,
                    ],
                ],
                'package' => null,
                'actual_weight' => null,
                'actual_length' => 12,
                'actual_width' => 11,
                'actual_height' => 10,
            ],
        ];
        $command->handle();
        $this->assertEquals($order->refresh()->state, OutboundOrder::STATE_UNCHARGED);
    }


    /**
     * 测试长宽高没有对应最长、最短 的情况，应当能修正
     */
    public function testHandleWithInvalidDimensions()
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        $order = factory(OutboundOrder::class)->create([
            'user_id' => $this->user->id,
            'state' => 'draft',
            'shipping_channel_key' => 'ZIPTO_EXP', // 该渠道是走的 osm
            'warehouse_id' => 1,
            'label_image_url' => '',
            'item_count' => 1,
            'created_at' => now(),
            'order_type' => OutboundOrder::TYPE_OUTBOUND_ORDER,
        ]);
        $order->changeState(OutboundOrder::STATE_SORTED);
        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id,
            'orderable_type' => OutboundOrder::class,
        ]);

        factory(OrderItem::class)->create([
            'orderable_id' => $order->id,
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodity->id,
            'count' => 1,
        ]);

        $command = new AutoOutboundEveryday();
        $command->query = [
            [
                'commodities' => [
                    [
                        'barCode' => $commodity->barCode,
                        'count' => 1,
                    ],
                ],
                'package' => null,
                'actual_weight' => null,
                'actual_length' => 10,
                'actual_width' => 11,
                'actual_height' => 12,
            ],
        ];
        $command->handle();
        $this->assertEquals($order->refresh()->state, OutboundOrder::STATE_UNCHARGED);
        $this->assertEquals($order->actual_length, 12);
        $this->assertEquals($order->actual_width, 11);
        $this->assertEquals($order->actual_height, 10);
    }


    /**
     * 测试渠道自动转换的情况
     */
    public function testHandleWithShippingChannelTransform()
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        $order = factory(OutboundOrder::class)->create([
            'user_id' => $this->user->id,
            'state' => 'draft',
            'shipping_channel_key' => 'ZIPTO_EXP',
            'warehouse_id' => 1,
            'label_image_url' => '',
            'item_count' => 1,
            'created_at' => now(),
            'order_type' => OutboundOrder::TYPE_OUTBOUND_ORDER,
        ]);
        $order->changeState(OutboundOrder::STATE_SORTED);
        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id,
            'orderable_type' => OutboundOrder::class,
        ]);

        factory(OrderItem::class)->create([
            'orderable_id' => $order->id,
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodity->id,
            'count' => 1,
        ]);

        $command = new AutoOutboundEveryday();
        $command->query = [
            [
                'commodities' => [
                    [
                        'barCode' => $commodity->barCode,
                        'count' => 1,
                    ],
                ],
                'package' => null,
                'actual_weight' => 500, //应当走 zipto_exp_plus 渠道
                'actual_length' => 10,
                'actual_width' => 11,
                'actual_height' => 12,
            ],
        ];
        $command->handle();
        $this->assertEquals($order->refresh()->state, OutboundOrder::STATE_UNCHARGED);
        $this->assertEquals($order->shipping_channel_key, 'ZIPTO_EXP_PLUS');
    }
}
