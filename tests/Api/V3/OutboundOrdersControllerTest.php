<?php

namespace Tests\Api\V3;

use App\BulkOutboundOrder;
use App\Commodity;
use App\Models\Temu\TemuQueryBatchOrderList;
use App\Models\WarehouseShippingChannel;
use App\OrderAddress;
use App\OrderItem;
use App\OutboundOrder;
use App\ShippingChannel;
use App\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\FeatureTestCase;

class OutboundOrdersV3ControllerTest extends FeatureTestCase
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
     * @group v3
     * @group osm
     * 查询物流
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
                "api/v3/outbound-orders/get-tracking-status",
                [
                    'shippingChannelKey' => $val,
                    'trackId' => $trackId,
                    'erpName' => User::ERP_MABANG
                ]
            );
            $this->assertEquals(
                json_encode($response->json()),
                json_encode(
                    ['delivery_description' => $curlReturn[0]['event_time'],
                    'delivery_status' => $curlReturn[0]['event_cn_description']]
                )
            );
        }
    }

    /**
     * User: Yan
     * DateTime: 2024/12/10
     * @return void
     * @group v3
     * 查询出库单列表
     */
    public function testIndex()
    {
        $this->prepareData();
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->get(route('api.v3.outboundOrders.index', [
            'erpName' => User::ERP_MABANG,
            'warehouseId' => 1,
        ]));
        $response->assertStatus(200);
        $data = $response->json('0');
        $this->assertArrayHasKey('items', $data);
        $this->assertArrayHasKey('commodity', $data['items'][0]);
        $this->assertArrayHasKey('ship_to', $data);
    }

    /**
     * User: Yan
     * DateTime: 2024/12/10
     * @return void
     * @group v3
     * 查询出库单详情
     */
    public function testShow()
    {
        $order = $this->prepareData();
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('GET', 'api/v3/outbound-orders/' . $order->orderId, [
            'erpName' => User::ERP_MABANG,
        ]);
        $response->assertStatus(200);
        $data = $response->json();
        $this->assertArrayHasKey('items', $data);
        $this->assertArrayHasKey('commodity', $data['items'][0]);
        $this->assertArrayHasKey('ship_to', $data);
    }

    /**
     * User: Yan
     * DateTime: 2024/12/10
     * @return void
     * @group v3
     * 查询ERP出库单详情
     */
    public function testErpShow()
    {
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('GET', 'api/v3/outbound-orders/erp/' . 1, [
            'erpName' => User::ERP_MABANG,
        ]);
        //找不到订单
        $response->assertStatus(422);
        $message = $response->json('message');
        $this->assertStringContainsString('找不到订单', $message);

        $order = $this->prepareData();

        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('GET', 'api/v3/outbound-orders/erp/' . $order->erp_order_id, [
            'erpName' => User::ERP_DIANXIAOMI,
        ]);
        $response->assertStatus(200);
        $data = $response->json();
        $this->assertArrayHasKey('items', $data);
        $this->assertArrayHasKey('commodity', $data['items'][0]);
        $this->assertArrayHasKey('ship_to', $data);
    }
    public function prepareData(): mixed
    {
        $order = factory(OutboundOrder::class)->create([
            'user_id'      => $this->user->id,
            'warehouse_id' => 1,
            'erp_order_id' => $this->faker->randomNumber(8),
            'erp_name'     => User::ERP_DIANXIAOMI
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
        //WarehouseShippingChannel

        return $order;
    }

    /**
     * @return void
     * @group v3
     * 创建出库单 失败
     * @group outboundOrdersStore
     */
    public function testOutboundOrdersStore()
    {
        $commodity = factory(Commodity::class)->create(['user_id' => $this->user->id]);
        $orderData = [
            'consigneeAddress' =>
                [
                    'country' => 'US',
                    'contactName' => 'NAME',
                    'street1' => '4101 W 42nd Pl, Chicago',
                    'city' => 'Chicago',
                    'state' => 'IL',
                    'postalCode' => '60632',
                    "phone" => "131000000",
                ],
            'items' => [
                [
                    'id' => $commodity->id,
                    'count' => $this->faker->numberBetween(1, 100)
                ],
            ],
            'shippingChannelKey' => 'ZIPTO_HD_LTL',
            'isSigcon' => false,
            'refNo' => 'can-123123',
            'shopName' => '店铺name',
            'remark' => '备注',
            'packageType' => 'custom',
            'erpName' => User::ERP_MABANG,
        ];

        $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->postJson(
            route('api.v3.outboundOrders.store'),
            $orderData
        )->assertStatus(422) //请选择其他渠道
        ->assertSee('\u6e20\u9053ZIPTO_HD_LTL\u4e0d\u53ef\u7528 \u8bf7\u9009\u62e9\u5176\u4ed6\u6e20\u9053');
        $orderData['shippingChannelKey'] = 'ZIPTO_EXP';
        factory(WarehouseShippingChannel::class)->create([
            'warehouse_id' => 1,
            'channel_key' => $orderData['shippingChannelKey'],
            'status' => WarehouseShippingChannel::STATUS_ACTIVE,
        ]);
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->postJson(
            route('api.v3.outboundOrders.store'),
            $orderData
        );
        $response->assertStatus(200);
    }

    /**
     * @return void
     * @group v3
     * /api/v3/outbound-orders/customer-label
     * 创建平台自提（上传）单
     */
    public function testCustomerLabel()
    {
        $commodity = factory(Commodity::class)->create(['user_id' => $this->user->id]);
        $orderData = [
            'boxes' => [
                [
                    'items' => [
                        [
                            'id' => $commodity->id,
                            'count' => 1
                        ]
                    ],
                    "labelImageFile" => "data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAABAAAAAQCAYAAAAf8/9hAAABjElEQVR42mNk",
                    "trackingNo" => "123456789",
                    "packageType" => "plastic"
                ]
            ],
            'deliveries' => [
                'reference1' => '987654321'
            ],
            'warehouseId' => 1,
            'erpName' => User::ERP_MABANG,
        ];
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('POST', 'api/v3/outbound-orders/customer-label', $orderData);
        $response->assertStatus(200);
    }

    /**
     * api.v3.outboundOrders.storeBillToThird
     * 创建出库单-第三方账单
     * @group v3
     */
    public function testBillToThird()
    {
//        {
//            "deliveries": [
//    {
//        "boxes": [
//        {
//            "items": [
//            {
//                "id": "692740273217867776",
//              "count": 1
//            },
//            {
//                "id": "692740272806825984",
//              "count": 1
//            }
//          ],
//          "packageType": "custom"
//        }
//      ],
//      "formData": {
//        "shipFrom": {
//            "contactName": "fahuoxin",
//          "phone": "dianhua"
//        },
//        "reference_1": "C1",
//        "reference_2": "C2",
//        "shippingChannelKey": "FedEx_GRD",
//        "billThirdParty": {
//            "billThirdPartyAccount": "zhanghao",
//          "billThirdPartyPostalCode": "youbian"
//        },
//        "shipTo": {
//            "contactName": "zs",
//          "phone": "13111111111",
//          "email": "12@qq.com",
//          "street1": "1111",
//          "street2": "22222",
//          "country": "US",
//          "state": "Z",
//          "city": "CS",
//          "postalCode": "40000"
//        }
//      }
//    }
//  ],
//  "warehouseId":1
//}
        $commodity = factory(Commodity::class)->create(['user_id' => $this->user->id]);
        $orderData = [
            'deliveries' => [
                [
                    'boxes' => [
                        [
                            'items' => [
                                [
                                    'id' => $commodity->id,
                                    'count' => 1
                                ]
                            ],
                            'packageType' => 'custom'
                        ]
                    ],
                    'formData' => [
                        'shipFrom' => [
                            'contactName' => 'fahuoxin',
                            'phone' => 'dianhua'
                        ],
                        'reference_1' => 'C1',
                        'reference_2' => 'C2',
                        'shippingChannelKey' => 'FedEx_GRD',
                        'billThirdParty' => [
                            'billThirdPartyAccount' => 'zhanghao',
                            'billThirdPartyPostalCode' => 'youbian'
                        ],
                        'shipTo' => [
                            'contactName' => 'zs',
                            'phone' => '13111111111',
                            'email' => "12@qq.com",
                            'street1' => '1111',
                            'street2' => '22222',
                            'country' => 'US',
                            'state' => 'Z',
                            'city' => 'CS',
                            'postalCode' => '40000'
                        ],
                    ],
                ]
            ],
            'warehouseId' => 1,
            'erpName' => User::ERP_MABANG,
        ];
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('POST', 'api/v3/outbound-orders/bill-to-third', $orderData);
        $response->assertStatus(200);
    }

    /**
     * @return void
     * 取消订单
     * /api/v3/outbound-orders/cancel-orders
     * @group v3
     */
    public function testCancelOrders()
    {
        //创建2个出库单
        $outboundOrder = factory(OutboundOrder::class)->create([
            'user_id' => $this->user->id,
            'shipping_channel_key' => 'FedEx_GRD'
        ]);
        $outboundOrder2 = factory(OutboundOrder::class)->create([
            'user_id' => $this->user->id,
            'shipping_channel_key' => 'FedEx_GRD',
        ]);
        $orderIds = [$outboundOrder->orderId, $outboundOrder2->orderId];
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->postJson(
            route('api.v3.outboundDirectOrders.cancel'),
            ['orderIds' => $orderIds, 'erpName' => User::ERP_MABANG]
        );
        $response->assertStatus(200);
        //查询出库单是否存在
        $selectCount = OutboundOrder::query()->whereIn('orderId', $orderIds)->count();
        $this->assertEquals(0, $selectCount);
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
        ])->get(route('api.v2.shipping-channels.index', ['erp_name' => User::ERP_SISHUN]))
        ->assertStatus(200)
        ->assertJsonFragment(['key' => $channelKey]); // 仅返回刚绑定的渠道
    }
    /**
     * 测试作废TEMU订单失败
     * @group Temu
     * @group v3
     */
    public function testDeleteOrderBlocked()
    {
        $outboundOrder = factory(OutboundOrder::class)->create([
            'user_id' => $this->user->id,
            'shipping_channel_key' => 'FedEx_GRD'
        ]);
        $batchOrderList = factory(TemuQueryBatchOrderList::class)
            ->create(['user_id' => $outboundOrder->user_id]);
        $batchOrderList->outbound_order_id = $outboundOrder->id;
        $batchOrderList->save();
        $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->postJson(route('api.v3.outboundDirectOrders.cancel'), ['orderIds' => [$outboundOrder->orderId], 'erpName' => User::ERP_MABANG])
            ->assertStatus(422) // 取消失败
            ->assertSee('\u8be5\u8ba2\u5355\u76ee\u5df2\u53d1\u9001\u81f3TEMU\uff0c\u8bf7\u5728TEMU\u4e2d\u64cd\u4f5c\u3002');
    }
}
