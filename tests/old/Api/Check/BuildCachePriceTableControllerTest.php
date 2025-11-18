<?php

namespace Check;

use App\Commodity;
use App\OutboundOrder;
use App\OutboundOrderDeliveryBox;
use App\OutboundOrderDeliveryBoxItem;
use App\Services\Business\Charge\ChargeItem;
use App\User;
use App\Warehouse;
use Database\Seeders\TestingSeeder;
use Tests\FeatureTestCase;

class BuildCachePriceTableControllerTest extends FeatureTestCase
{
    public function setUp(): void
    {
        // @codingStandardsIgnoreStart
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mock("user_panel", function ($mock) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
            $mock->shouldReceive('getUser')->withAnyArgs()->andReturn([
                'balance' => 1000,
                'credit' => 1000,
                'wallets' => [],
            ]);
            $mock->shouldReceive('charge')->withAnyArgs();
            $mock->shouldReceive('getVendorConfig')->withAnyArgs();
            $mock->shouldReceive('getOneDiscount')->withAnyArgs();
            $mock->shouldReceive('getChargeNames')->withAnyArgs()->andReturn($this->getChargeNamesMockData());
            $mock->shouldReceive('getChargePackages')->withAnyArgs()->andReturn([new ChargeItem('处理费', 1)]);
        });
    }

    /**
     * 测试构建出库单价格表webhook
     * @group testBuildOutboundOrderCachePriceTable
     * @return void
     */
    public function testBuildOutboundOrderCachePriceTable()
    {
        $user = User::first();
        $user->erp_names = 'Mabang';
        $user->save();

        $order = factory(OutboundOrder::class)->create([
            'user_id' => $user->id,
            'order_type' => OutboundOrder::TYPE_TRANSFER,
            'currency' => Warehouse::CURRENCY_USD,
            'shipping_channel_key' => 'FedEx_GRD',
        ]);

        $box = factory(OutboundOrderDeliveryBox::class)->create([
            'order_id' => $order->id,
        ]);
        $bulkCommodity = factory(Commodity::class)->create([
            'user_id' => $user->id,
        ]);
        factory(OutboundOrderDeliveryBoxItem::class)->create([
            'box_id' => $box->id,
            'commodity_id' => $bulkCommodity->id,
            'count' => 1,
        ]);
        $order->items()->create([
            'commodity_id' => $bulkCommodity->id,
            'count' => 1,
        ]);

        $order->shipTo()->create([
            'name' => 'test',
            'address' => 'test',
            'city' => 'test',
            'state' => 'test',
            'zip' => 'test',
            'country' => 'test',
        ]);

        $order->state = OutboundOrder::STATE_UNCHARGED;
        $order->save();
        $order = OutboundOrder::find($order->id);
        $data = [
            'outbound_order_id' => $order->id,
        ];

        $this->postJson(route('outbound.order.build.cache.price.table'), $data, ['Authorization' => 'Bearer ' . config('check.tokens.data-compass_token')])
            ->assertStatus(200)->assertJsonFragment([
                'outbound_order_id' => $order->id,
                "price_table" => [
                    "items" => [
                        0 => [
                            "name" => "处理费",
                            "base" => 1,
                            "operation" => [],
                            "addtion" => [],
                            "logMeta" => [],
                            "price" => 1.0,
                        ],
                    ],
                    "sum" => 1.0
                ]
            ]);
        // @codingStandardsIgnoreEnd
    }
}
