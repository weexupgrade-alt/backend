<?php

namespace Tests\Api\V1;

use App\Commodity;
use App\Models\Temu\TemuQueryBatchOrderList;
use App\Models\WarehouseShippingChannel;
use App\OrderAddress;
use App\OrderItem;
use App\OutboundOrder;
use App\ShippingChannel;
use App\User;
use Carbon\Carbon;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\FeatureTestCase;

class OutboundOrdersControllerTest extends FeatureTestCase
{
    use \phpmock\phpunit\PHPMock;
    use WithFaker;
    use DatabaseTransactions;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);

        $this->user = User::find(80000);
        $this->user->api_token = str_random(10);
        $this->user->save();
    }

    /**
     * @group osm
     */
    public function testGetTrackStatus()
    {
        $channelKeys = ['DHL_EC_EXP', 'DHL_EC_MAX', 'ZIPTO_EXP', 'ZIPTO_EXP_PLUS'];
        $trackId = "9274890240789715724706";
        factory(OutboundOrder::class)->create([
            "tracking_no" => $trackId
        ]);
        $curlReturn = [
            [
                'channel'               => 'UPS',
                'city'                  => 'PARAMUS',
                'state'                 => 'NJ',
                'country'               => 'US',
                'country_code'          => 'US',
                'postal_code'           => '60632',
                'time_zone'             => 'America/New_York',
                'event_time'            => '2024-03-16T14:00:01Z',
                'event_code'            => 'DELIVERED',
                'event_description'     => 'delivered',
                'event_cn_description'  => '送达',
            ],
        ];
        $curl = $this->getFunctionMock('App\Services\Logistics', 'curl_exec');
        $curl->expects($this->any())->willReturn(json_encode($curlReturn));

        foreach ($channelKeys as $val) {
            $response = $this->withHeaders([
                'Authorization' => 'Bearer ' . $this->user->api_token
            ])->postJson(
                "api/v1/outbound-orders/get-tracking-status",
                [
                    'shipping_channel_key' => $val,
                    'track_id' => $trackId
                ]
            );
            $this->assertEquals(json_encode($response->json()), json_encode(['delivery_description' => $curlReturn[0]['event_time'], 'delivery_status' => $curlReturn[0]['event_cn_description']]));
        }
    }

    public function testOutboundOrdersStoreWithPackageType()
    {
        $commodity = factory(Commodity::class)->create(['user_id' => $this->user->id]);
        factory(WarehouseShippingChannel::class)->create(['warehouse_id' => 1, 'channel_key' => 'FedEx_GRD']);
        $orderData = [
            'warehouse_id' => 1,
            'erp_name' => User::ERP_SISHUN,
            'erp_order_id' => $this->faker->randomNumber(),
            'ref_no' => $this->faker->word(),
            'shop_name' => $this->faker->word(),
            'shipping_channel_key' => 'FedEx_GRD',
            'is_sigcon' => false,
            'sku_info' => $this->faker->word(),
            'remark' => $this->faker->sentence(),
            'is_package' => false,
            'orderType' => 'outbound_order',
            'consigneeAddress' => [
                'country' => 'US',
                'contact_name' => 'TEST NAME',
                'street1' => '4101 W 42nd Pl, Chicago',
                'city' => 'Chicago',
                'state' => 'IL',
                'postal_code' => '60632',
            ],
            'items' => [
                [
                    'key' => $commodity->id,
                    'count' => $this->faker->numberBetween(1, 100)
                ],
            ],
        ];
        //post wrong package type
        $orderData['package_type'] = 'wrong_package_type';
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->postJson(
            route('api.v1.outboundOrders.store'),
            $orderData
        );
        $response->assertStatus(400);

        //post with package type is null
        $orderData['package_type'] = null;
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->postJson(
            route('api.v1.outboundOrders.store'),
            $orderData
        );
        $response->assertStatus(200);
        $order = OutboundOrder::latest()->first();
        $this->assertEquals($order->is_package, false);
        $this->assertEquals($order->package_type, null);

        // post right package type
        $orderData['package_type'] = OutboundOrder::PACKAGE_TYPE_BUBBLE;
        $orderData['erp_order_id'] = $this->faker->numberBetween(1, 10000);
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->postJson(
            route('api.v1.outboundOrders.store'),
            $orderData
        );
        $response->assertStatus(200);
        $order = OutboundOrder::latest('id')->first();
        $this->assertEquals($order->is_package, true);
        $this->assertEquals($order->package_type, OutboundOrder::PACKAGE_TYPE_BUBBLE);
    }


    public function testIndex()
    {
        $this->prepareData();
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->get(route('api.v1.outboundOrders.index', [
            'erp_name' => User::ERP_MABANG
        ]));
        $response->assertStatus(200);
        $data = $response->json('0');
        $this->assertArrayHasKey('items', $data);
        $this->assertArrayHasKey('commodity', $data['items'][0]);
        $this->assertArrayHasKey('ship_to', $data);
    }

    public function testShow()
    {
        $order = $this->prepareData();
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->get(route('api.v1.outboundOrders.show', [
            'orderId' => $order->orderId,
            'erp_name' => User::ERP_MABANG
        ]));
        $response->assertStatus(200);
        $data = $response->json();
        $this->assertArrayHasKey('items', $data);
        $this->assertArrayHasKey('commodity', $data['items'][0]);
        $this->assertArrayHasKey('ship_to', $data);
    }

    public function prepareData(): mixed
    {
        $order = factory(OutboundOrder::class)->create([
            'user_id' => $this->user->id,
            'warehouse_id' => 1
        ]);
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        factory(OrderItem::class)->create([
            'orderable_id' => $order['id'],
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodity['id'],
            'count' => 1,
        ]);
        factory(OrderAddress::class)->create([
            'orderable_id' => $order['id'],
            'orderable_type' => OutboundOrder::class,
        ]);
        return $order;
    }

    public function testOutboundOrdersStoreFail()
    {
        $commodity = factory(Commodity::class)->create(['user_id' => $this->user->id]);
        $orderData = [
            'warehouse_id' => 1,
            'erp_name' => User::ERP_SISHUN,
            'erp_order_id' => $this->faker->randomNumber(),
            'ref_no' => $this->faker->word(),
            'shop_name' => $this->faker->word(),
            'shipping_channel_key' => 'FedEx_GRD',
            'is_sigcon' => false,
            'sku_info' => $this->faker->word(),
            'remark' => $this->faker->sentence(),
            'is_package' => false,
            'orderType' => 'outbound_order',
            'consigneeAddress' => [
                'country' => 'US',
                'contact_name' => 'TEST NAME',
                'street1' => '4101 W 42nd Pl, Chicago',
                'city' => 'Chicago',
                'state' => 'IL',
                'postal_code' => '60632',
            ],
            'items' => [
                [
                    'key' => $commodity->id,
                    'count' => $this->faker->numberBetween(1, 100)
                ],
            ],
        ];

        $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->postJson(
            route('api.v1.outboundOrders.store'),
            $orderData
        )->assertStatus(400) //请选择其他渠道

        ->assertSee('\u8bf7\u9009\u62e9\u5176\u4ed6\u6e20\u9053');
        $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->postJson(
            route('api.v1.outboundDirectOrders.store'),
            $orderData
        )->assertStatus(400) //请选择其他渠道
        ->assertSee('\u8bf7\u9009\u62e9\u5176\u4ed6\u6e20\u9053');
    }
    public function testGetShippingChannel()
    {
        // 清空数据库已有渠道
        WarehouseShippingChannel::where('warehouse_id', 1)->delete();
        $channels = ShippingChannel::all()->map(function ($channel) {
            if ($channel->getAttribute('disabled') == false) {
                return $channel->getAttribute('key');
            }
        })->filter();
        $channelKey = $this->faker->randomElement($channels);
        // 创建仓库绑定渠道
        factory(WarehouseShippingChannel::class)->create(['warehouse_id' => 1, 'channel_key' => $channelKey]);
        $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->get(route('api.v1.shipping-channels.index', ['erp_name' => User::ERP_SISHUN]))
        ->assertStatus(200)
        ->assertJsonFragment(['key' => $channelKey]); // 仅返回刚绑定的渠道
    }
    /**
     * 测试作废TEMU订单失败
     * @group Temu
     */
    public function testDeleteTemuOrderBlocked()
    {
        $outboundOrder = factory(OutboundOrder::class)->create([
            'user_id' => $this->user->id,
            'shipping_channel_key' => 'FedEx_GRD'
        ]);
        $batchOrderList = factory(TemuQueryBatchOrderList::class)->create(['user_id' => $outboundOrder->user_id]);
        $batchOrderList->outbound_order_id = $outboundOrder->id;
        $batchOrderList->save();
        $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->postJson(route('api.v1.outboundDirectOrders.cancel'), ['orderIds' => [$outboundOrder->orderId]])
            ->assertStatus(400) // 取消失败
            ->assertSee('\u53d6\u6d88\u5931\u8d25');
    }
}
