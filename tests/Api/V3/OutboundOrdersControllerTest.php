<?php

namespace Tests\Api\V3;

use App\BulkOutboundOrder;
use App\Commodity;
use App\Models\WarehouseShippingChannel;
use App\OrderAddress;
use App\OrderItem;
use App\OutboundOrder;
use App\OutboundOrderDelivery;
use App\OutboundOrderDeliveryBox;
use App\OutboundOrderDeliveryBoxItem;
use App\OutboundOrderDeliveryItem;
use App\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\FeatureTestCase;

use function Symfony\Component\Translation\t;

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
        //不支持不支持的ERP, 请联系客服
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('GET', 'api/v3/shipping-channels/tracking-info', [
            'shippingChannelKey' => 'ZIPTO_EXP',
            'multiTrackingNumbers' => '123456789',
            'erpName' => 'test'
        ]);
        $response->assertStatus(422);
        $resMessage = $response->json('message');
        $this->assertStringContainsString('不支持的ERP, 请联系客服', $resMessage);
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
            ])->json(
                'GET',
                "api/v3/shipping-channels/tracking-info",
                [
                    'shippingChannelKey' => $val,
                    'multiTrackingNumbers' => $trackId,
                    'erpName' => User::ERP_MABANG
                ]
            );
            $response->assertStatus(200);
        }
        //查询,'ZIPTO_PS', 'ZIPTO_LTWT', 'USPS_PM'
        $channelKeys = ['ZIPTO_PS', 'ZIPTO_LTWT', 'USPS_PM'];
        foreach ($channelKeys as $val) {
            $response = $this->withHeaders([
                'Authorization' => 'Bearer ' . $this->user->api_token
            ])->json(
                'GET',
                "api/v3/shipping-channels/tracking-info",
                [
                    'shippingChannelKey' => $val,
                    'multiTrackingNumbers' => $trackId,
                    'erpName' => User::ERP_MABANG
                ]
            );
            //渠道不可用 请选择其他渠道
            $response->assertStatus(422);
            $resMessage = $response->json('message');
            $this->assertStringContainsString('渠道不可用 请选择其他渠道', $resMessage);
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
        $order = factory(OutboundOrder::class)->create([
            'user_id'      => $this->user->id,
            'warehouse_id' => 1,
            'erp_order_id' => $this->faker->randomNumber(8),
            'erp_name'     => User::ERP_DIANXIAOMI,
            'stock_sufficiency' => false,
            'is_transport' => true,
            'order_type' => OutboundOrder::TYPE_OUTBOUND_ORDER,
            'shipping_channel_key' => 'FedEx_GRD',
            'item_count' => 3,
            'delivery_info' => '在途',
        ]);
        //订单改为在途
        $order->update(['state' => 'finished']);
        //delivery
        factory(OutboundOrderDelivery::class)->create([
            'order_id' => $order->id,
            'custom_channel' => 1,
            'reference_1' => '123456789',
        ]);
        //创建一个商品
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
            'SKU' => 'SKU' . $this->faker->randomNumber(8),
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
            'contact_name' => 'NAME',
        ]);
        //succeed
        $responseData = [
            'erpName' => User::ERP_MABANG,
            'warehouseId' => $order->warehouse_id,
            'createdAtDateRange' => $order->created_at->toDateString() . ' - ' . $order->created_at->toDateString(),
            'multiOrderIds' => $order->orderId,
            'multiErpOrderIds' => $order->erp_order_id,
            'isOutOfStock' => true,
            'isTransport' => true,
            'isCustomChannel' => true,
            'orderType' => OutboundOrder::TYPE_OUTBOUND_ORDER,
            'multiBarCodeOrSKU' => $commodity->SKU,
            'shippingChannelKey' => $order->shipping_channel_key,
            'isMultiOrder' => false,
            'trackingStatus' => '在途',
            'refNo' => '123456789',
            'contactName' => 'NAME',
        ];
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->get(route('api.v3.outboundOrders.index', $responseData));
        $response->assertStatus(200);

        $resData = $response->json('data.data');
        $this->assertEquals($order->orderId, $resData[0]['orderId']);
        //fail
        //OutboundOrderDelivery custom_channel改为1
        factory(OutboundOrderDelivery::class)->create([
            'order_id' => $order->id,
            'custom_channel' => 1,
            'reference_1' => '123456789',
        ]);
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->get(route('api.v3.outboundOrders.index', [
            'erpName' => User::ERP_MABANG,
            'warehouseId' => $order->warehouse_id,
            'createdAtDateRange' => $order->created_at->toDateString() . ' - ' . $order->created_at->toDateString(),
            'multiOrderIds' => $order->orderId,
            'isOutOfStock' => true,
            'isTransport' => true,
            'isCustomChannel' => true,
            'orderType' => OutboundOrder::TYPE_OUTBOUND_ORDER,
            'multiBarCodeOrSKU' => $commodity->SKU,
            'shippingChannelKey' => $order->shipping_channel_key,
            'trackingStatus' => '在途',
            'refNo' => '123456789',
            'contactName' => 'NAME',
        ]));
        $response->assertStatus(200);
        $redData = $response->json('data.data');
        $this->assertEquals(1, count($redData));

        //查询时间范围不能超过三个月
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->get(route('api.v3.outboundOrders.index', [
            'erpName' => User::ERP_MABANG,
            'createdAtDateRange' => $order->created_at->toDateString() . ' - ' . $order->created_at->addMonths(4)->toDateString(),
        ]));

        $message = $response->json('message');
        $this->assertStringContainsString('查询时间范围不能超过三个月', $message);

        //错误状态查询
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->get(route('api.v3.outboundOrders.index', [
            'erpName' => User::ERP_MABANG,
            'currentState' => 'confirmed'
        ]));
        $response->assertStatus(400);

        //错误状态查询
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->get(route('api.v3.outboundOrders.index', [
            'erpName' => User::ERP_MABANG,
            'currentState' => 'deleted'
        ]));
        $response->assertStatus(400);

        //查询不到订单
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->get(route('api.v3.outboundOrders.index', [
            'erpName' => User::ERP_MABANG,
            'warehouseId' => $order->warehouse_id,
            'createdAtDateRange' => $order->created_at->toDateString() . ' - ' . $order->created_at->toDateString(),
        ]));
        $response->assertStatus(200);

        //不传erp
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->get(route('api.v3.outboundOrders.index', [
            'warehouseId' => $order->warehouse_id,
            'startDate' => $order->created_at->toDateString(),
            'endDate' => $order->created_at->toDateString(),
            'orderIds' => $order->orderId,
        ]));
        $response->assertStatus(400);

        //错误的erp
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->get(route('api.v3.outboundOrders.index', [
            'erpName' => 'test',
            'warehouseId' => $order->warehouse_id,
            'createdAtDateRange' => $order->created_at->toDateString() . ' - ' . $order->created_at->toDateString(),
            'orderIds' => $order->orderId,
        ]));
        $response->assertStatus(422);
        //\u4e0d\u652f\u6301\u7684ERP,\u8bf7\u8054\u7cfb\u5ba2\u670d
        $message = $response->json('message');
        $this->assertStringContainsString('不支持的ERP, 请联系客服', $message);

        //创建一个大宗订单
        $bulkOrder = factory(BulkOutboundOrder::class)->create([
            'user_id' => $this->user->id,
            'warehouse_id' => 1,
            'order_type' => BulkOutboundOrder::TYPE_TRANSFER
        ]);
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->get(route('api.v3.outboundOrders.index', [
            'erpName' => User::ERP_MABANG,
            'warehouseId' => $bulkOrder->warehouse_id,
            'OrderType' => BulkOutboundOrder::TYPE_TRANSFER,
        ]));
        $response->assertStatus(200);
        $resData = $response->json('data.data');
        $this->assertEquals($bulkOrder->orderId, $resData[0]['orderId']);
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
        //创建deliveries
        factory(OutboundOrderDelivery::class)->create([
            'order_id' => $order->id,
            'custom_channel' => 0,
            'reference_1' => '123456789',
        ]);
        //创建一个商品
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
            'SKU' => 'SKU' . $this->faker->randomNumber(8),
        ]);
        factory(OrderItem::class)->create([
            'orderable_id' => $order['id'],
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodity['id'],
            'count' => 1,
        ]);
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('GET', 'api/v3/outbound-orders/' . $order->orderId, [
            'erpName' => User::ERP_MABANG,
        ]);
        $response->assertStatus(200);
        $data = $response->content();
        $this->assertStringContainsString('items', $data);
        //不传erp
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('GET', 'api/v3/outbound-orders/' . $order->orderId);
        $response->assertStatus(400);
        //错误的erp
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('GET', 'api/v3/outbound-orders/' . $order->orderId, [
            'erpName' => 'test',
        ]);
        $response->assertStatus(422);
        $message = $response->json('message');
        $this->assertStringContainsString('不支持的ERP, 请联系客服', $message);
        $order = factory(BulkOutboundOrder::class)->create([
            'user_id'      => $this->user->id,
            'warehouse_id' => 1,
            'erp_order_id' => $this->faker->randomNumber(8),
            'erp_name'     => User::ERP_DIANXIAOMI,
            'order_type' => BulkOutboundOrder::TYPE_CUSTOMER_LABEL,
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
        //创建deliveries
        factory(OutboundOrderDelivery::class)->create([
            'order_id' => $order->id,
            'custom_channel' => 0,
            'reference_1' => '123456789',
        ]);
        //创建一个商品
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
            'SKU' => 'SKU' . $this->faker->randomNumber(8),
        ]);
        factory(OrderItem::class)->create([
            'orderable_id' => $order['id'],
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodity['id'],
            'count' => 1,
        ]);
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('GET', 'api/v3/outbound-orders/' . $order->orderId, [
            'erpName' => User::ERP_MABANG,
        ]);
        $response->assertStatus(200);
    }

    /**
     * @return void
     * 查询大宗出库单
     * @group v3
     */
    public function testBulkShow()
    {
        //创建一个bulk订单
        $outboundOrder = factory(BulkOutboundOrder::class)->create([
            'user_id' => $this->user->id,
            'warehouse_id' => 1,
            'order_type' => BulkOutboundOrder::TYPE_CUSTOMER_LABEL, // 三方面单
        ]);
        $delivery = factory(OutboundOrderDelivery::class)->create([
            'order_id' => $outboundOrder->id,
            'shipping_channel_key' => null,
        ]);
        $box = factory(OutboundOrderDeliveryBox::class)->create([
            'delivery_id' => $delivery->id,
            'type' => 'box',
        ]);
        $bulkCommodity = factory(Commodity::class)->create([
            'user_id' => $outboundOrder->user_id,
            'weight' => 10,
            'length' => 10,
            'width' => 10,
            'height' => 10,
        ]);
        factory(OutboundOrderDeliveryBoxItem::class)->create([
            'box_id' => $box->id,
            'commodity_id' => $bulkCommodity->id,
            'count' => 1,
        ]);
        factory(OutboundOrderDeliveryItem::class)->create([
            'delivery_id' => $delivery->id,
            'commodity_id' => $bulkCommodity->id,
            'count' => 1,
        ]);
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('GET', 'api/v3/outbound-orders/' . $outboundOrder->orderId, [
            'erpName' => User::ERP_MABANG,
        ]);
        $response->assertStatus(200);
    }

    /**
     * User: Yan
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
        $data = $response->content();
        $this->assertStringContainsString('items', $data);
        //创建一个bulk订单
        $bulkOrder = factory(BulkOutboundOrder::class)->create([
            'user_id' => $this->user->id,
            'erp_order_id' => 'O' . $this->faker->randomNumber(8),
            'erp_name' => User::ERP_DIANXIAOMI,
        ]);
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('GET', 'api/v3/outbound-orders/erp/' . $bulkOrder->erp_order_id, [
            'erpName' => User::ERP_DIANXIAOMI,
        ]);
        $response->assertStatus(200);
        $data = $response->content();
        $this->assertStringContainsString('items', $data);
    }
    public function prepareData(): mixed
    {
        $order = factory(OutboundOrder::class)->create([
            'user_id'      => $this->user->id,
            'warehouse_id' => 1,
            'erp_order_id' => $this->faker->randomNumber(8),
            'erp_name'     => User::ERP_DIANXIAOMI,
            'stock_sufficiency' => true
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

    /**
     * @return void
     * @group v3
     * 创建出库单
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
                    'commodityId' => $commodity->id,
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
            'orderType' => 'outbound_order',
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
        //错误的产品id
        $orderData['items'][0]['commodityId'] = "3333333333";
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->postJson(
            route('api.v3.outboundOrders.store'),
            $orderData
        );
        $response->assertStatus(422);
        //产品ID不存在
        $message = $response->json('message');
        $this->assertStringContainsString('产品ID不存在', $message);
        //错误的erp
        $orderData['erpName'] = 'test';
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->postJson(
            route('api.v3.outboundOrders.store'),
            $orderData
        );
        $response->assertStatus(422);
        $message = $response->json('message');
        $this->assertStringContainsString('不支持的ERP, 请联系客服', $message);
        //错误的渠道shippingChannelKey
        $orderData['erpName'] = User::ERP_MABANG;
        $orderData['shippingChannelKey'] = 'TEXT';
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->postJson(
            route('api.v3.outboundOrders.store'),
            $orderData
        );
        $response->assertStatus(422);
    }

    /**
     * @return void
     * @group v3
     * /api/v3/outbound-orders
     * 创建平台自提（上传）单
     */
    public function testCustomerLabel()
    {
        $commodity = factory(Commodity::class)->create(['user_id' => $this->user->id]);
        $orderData = [
            'boxes' => [
                [
                    'boxId' => 1,
                    'items' => [
                        [
                            'commodityId' => $commodity->id,
                            'count' => 1
                        ]
                    ],
                    "labelImageFileBase64" => "data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAABAAAAAQCAYAAAAf8/9hAAABjElEQVR42mNk",
                    "trackingNumber" => "123456789",
                    "packageType" => "plastic"
                ]
            ],
            'deliveries' => [
                'reference1' => '987654321'
            ],
            'warehouseId' => 1,
            'erpName' => User::ERP_MABANG,
            'orderType' => 'customer_label'
        ];
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('POST', 'api/v3/outbound-orders', $orderData);
        $response->assertStatus(200);
        //不传erp
        $orderData['shippingChannelKey'] = 'ZIPTO_EXP';
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->postJson(
            route('api.v3.outboundOrders.store'),
            $orderData
        );
        $response->assertStatus(422);
        //错误的erp
        $orderData['erpName'] = 'test';
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->postJson(
            route('api.v3.outboundOrders.store'),
            $orderData
        );
        $response->assertStatus(422);
        $message = $response->json('message');
        $this->assertStringContainsString('不支持的ERP, 请联系客服', $message);
    }

    /**
     * api.v3.outboundOrders.storeBillToThird
     * 创建出库单-第三方账单
     * @group v3
     */
    public function testBillToThird()
    {
        $commodity = factory(Commodity::class)->create(['user_id' => $this->user->id]);
        $orderData = [
            'deliveries' => [
                [
                    'boxes' => [
                        [
                            'boxId' => 1,
                            'items' => [
                                [
                                    'commodityId' => $commodity->id,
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
            'orderType' => 'bill_to_third',
            'isTransport' => true,
        ];
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('POST', 'api/v3/outbound-orders', $orderData);
        $response->assertStatus(200);
        //禁止创建多个发货单
        $orderData['deliveries'][] = [
            'boxes' => [
                [
                    'boxId' => 1,
                    'items' => [
                        [
                            'commodityId' => $commodity->id,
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
        ];
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('POST', 'api/v3/outbound-orders', $orderData);
        $response->assertStatus(422);
        $message = $response->json('message');
        $this->assertStringContainsString('禁止创建多个发货单', $message);
        //错误的erp
        $orderData['erpName'] = 'test';
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->postJson(
            route('api.v3.outboundOrders.store'),
            $orderData
        );
        $response->assertStatus(422);
        $message = $response->json('message');
        $this->assertStringContainsString('不支持的ERP, 请联系客服', $message);
    }

    /**
     * @return void
     * 取消订单
     * @group v3
     */
    public function testCancelOrders()
    {
        $outboundOrder = factory(OutboundOrder::class)->create([
            'user_id' => $this->user->id,
            'shipping_channel_key' => 'FedEx_GRD'
        ]);
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('DELETE', 'api/v3/outbound-orders/' . $outboundOrder->orderId, [
            'erpName' => User::ERP_MABANG,
        ]);
        $response->assertStatus(200);
        //查询出库单是否存在
        $selectCount = OutboundOrder::query()->where('orderId', $outboundOrder->orderId)->count();
        $this->assertEquals(0, $selectCount);
        //'订单不存在: ' . $orderId
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('DELETE', 'api/v3/outbound-orders/' . 3333, [
            'erpName' => User::ERP_MABANG,
        ]);
        $response->assertStatus(422);
        $message = $response->json('message');
        $this->assertStringContainsString('订单不存在: 3333', $message);
        //不传erp
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('DELETE', 'api/v3/outbound-orders/' . $outboundOrder->orderId);
        $response->assertStatus(400);
        //错误的erp
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('DELETE', 'api/v3/outbound-orders/' . $outboundOrder->orderId, [
            'erpName' => 'test',
        ]);
        $response->assertStatus(422);
    }

    /**
     * User: Yan
     * DateTime: 2024/12/17
     * 运费计算
     * @group v3
     */
    public function testShippingChargeCalculate()
    {
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('POST', 'api/v3/shipping-channels/charge-calculate', [
            'countryCode' => 'US',
            'postalCode' => '60632',
            'weight' => 1,
            'length' => 1,
            'height' => 1,
            'width' => 1,
            'state' => 'USA',
            'warehouseId' => '1',
            'erpName' => User::ERP_MABANG,
        ]);
        $response->assertStatus(200);
        //不支持的ERP, 请联系客服
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('POST', 'api/v3/shipping-channels/charge-calculate', [
            'countryCode' => 'US',
            'postalCode' => '60632',
            'weight' => 1,
            'length' => 1,
            'height' => 1,
            'width' => 1,
            'state' => 'USA',
            'warehouseId' => '1',
            'erpName' => 'test',
        ]);
        $response->assertStatus(422);
        $responseData = json_decode($response->content(), true);
        $this->assertEquals('不支持的ERP, 请联系客服', $responseData['message']);
    }

    /**
     * User: Yan
     * @return void
     * @group v3
     * 更新物流信息
     */
    public function testUpdateTracking()
    {
        $order = factory(BulkOutboundOrder::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
            'order_type' => BulkOutboundOrder::TYPE_TRANSFER
        ]);
        $delivery = factory(OutboundOrderDelivery::class)->create([
            'order_id' => $order->id,
        ]);
        $box = factory(OutboundOrderDeliveryBox::class)->create([
            'delivery_id' => $delivery->id,
            'tracking_no' => '123456789',
        ]);

        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('PUT', '/api/v3/outbound-orders/update-tracking/' . $box->tracking_no, [
            'erpName' => User::ERP_MABANG,
            'labelImageFileBase64' => 'data:image/jpeg;base64,/9j/4AAQSkZJRgABAQAAAQABAAD/4gIoSUNDX1BST0ZJTEUAAQEAAAIYAAAAAAIQAABtbnRyUkdCIFhZWiAAAAAAAAAAAAAAAABhY3NwAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAQAA9tYAAQAAAADTLQAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAlkZXNjAAAA8AAAAHRyWFlaAAABZAAAABRnWFlaAAABeAAAABRiWFlaAAABjAAAABRyVFJDAAABoAAAAChnVFJDAAABoAAAAChiVFJDAAABoAAAACh3dHB0AAAByAAAABRjcHJ0AAAB3AAAADxtbHVjAAAAAAAAAAEAAAAMZW5VUwAAAFgAAAAcAHMAUgBHAEIAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAFhZWiAAAAAAAABvogAAOPUAAAOQWFlaIAAAAAAAAGKZAAC3hQAAGNpYWVogAAAAAAAAJKAAAA',
            'packingSlipFileBase64' => 'data:image/jpeg;base64,/9j/4AAQSkZJRgABAQAAAQABAAD/4gIoSUNDX1BST0ZJTEUAAQEAAAIYAAAAAAIQAABtbnRyUkdCIFhZWiAAAAAAAAAAAAAAAABhY3NwAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAQAA9tYAAQAAAADTLQAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAlkZXNjAAAA8AAAAHRyWFlaAAABZAAAABRnWFlaAAABeAAAABRiWFlaAAABjAAAABRyVFJDAAABoAAAAChnVFJDAAABoAAAAChiVFJDAAABoAAAACh3dHB0AAAByAAAABRjcHJ0AAAB3AAAADxtbHVjAAAAAAAAAAEAAAAMZW5VUwAAAFgAAAAcAHMAUgBHAEIAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAFhZWiAAAAAAAABvogAAOPUAAAOQWFlaIAAAAAAAAGKZAAC3hQAAGNpYWVogAAAAAAAAJKAAAA',
        ]);
        $response->assertStatus(200);

        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('PUT', '/api/v3/outbound-orders/update-tracking/' . 123123, [
            'erpName' => User::ERP_MABANG,
            'labelImageFileBase64' => 'data:image/jpeg;base64,/9j/4AAQSkZJRgABAQAAAQABAAD/4gIoSUNDX1BST0ZJTEUAAQEAAAIYAAAAAAIQAABtbnRyUkdCIFhZWiAAAAAAAAAAAAAAAABhY3NwAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAQAA9tYAAQAAAADTLQAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAlkZXNjAAAA8AAAAHRyWFlaAAABZAAAABRnWFlaAAABeAAAABRiWFlaAAABjAAAABRyVFJDAAABoAAAAChnVFJDAAABoAAAAChiVFJDAAABoAAAACh3dHB0AAAByAAAABRjcHJ0AAAB3AAAADxtbHVjAAAAAAAAAAEAAAAMZW5VUwAAAFgAAAAcAHMAUgBHAEIAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAFhZWiAAAAAAAABvogAAOPUAAAOQWFlaIAAAAAAAAGKZAAC3hQAAGNpYWVogAAAAAAAAJKAAAA',
            'packingSlipFileBase64' => 'data:image/jpeg;base64,/9j/4AAQSkZJRgABAQAAAQABAAD/4gIoSUNDX1BST0ZJTEUAAQEAAAIYAAAAAAIQAABtbnRyUkdCIFhZWiAAAAAAAAAAAAAAAABhY3NwAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAQAA9tYAAQAAAADTLQAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAlkZXNjAAAA8AAAAHRyWFlaAAABZAAAABRnWFlaAAABeAAAABRiWFlaAAABjAAAABRyVFJDAAABoAAAAChnVFJDAAABoAAAAChiVFJDAAABoAAAACh3dHB0AAAByAAAABRjcHJ0AAAB3AAAADxtbHVjAAAAAAAAAAEAAAAMZW5VUwAAAFgAAAAcAHMAUgBHAEIAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAFhZWiAAAAAAAABvogAAOPUAAAOQWFlaIAAAAAAAAGKZAAC3hQAAGNpYWVogAAAAAAAAJKAAAA',
        ]);
        //找不到订单(Box)，请重新确认Tracking
        $response->assertStatus(422);
        $message = $response->json('message');
        $this->assertStringContainsString('找不到订单(Box)，请重新确认Tracking', $message);
        //不传erp
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('PUT', '/api/v3/outbound-orders/update-tracking/' . $box->tracking_no, [
            'labelImageFileBase64' => 'data:image/jpeg;base64,/9j/4AAQSkZJRgABAQAAAQABAAD/4gIoSUNDX1BST0ZJTEUAAQEAAAIYAAAAAAIQAABtbnRyUkdCIFhZWiAAAAAAAAAAAAAAAABhY3NwAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAQAA9tYAAQAAAADTLQAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAlkZXNjAAAA8AAAAHRyWFlaAAABZAAAABRnWFlaAAABeAAAABRiWFlaAAABjAAAABRyVFJDAAABoAAAAChnVFJDAAABoAAAAChiVFJDAAABoAAAACh3dHB0AAAByAAAABRjcHJ0AAAB3AAAADxtbHVjAAAAAAAAAAEAAAAMZW5VUwAAAFgAAAAcAHMAUgBHAEIA'
        ]);
        $response->assertStatus(400);
        //错误的erp
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('PUT', '/api/v3/outbound-orders/update-tracking/' . $box->tracking_no, [
            'erpName' => 'test',
            'labelImageFileBase64' => 'data:image/jpeg;base64,/9j/4AAQSkZJRgABAQAAAQABAAD/4gIoSUNDX1BST0ZJTEUAAQEAAAIYAAAAAAIQAABtbnRyUkdCIFhZWiAAAAAAAAAAAAAAAABhY3NwAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAQAA9tYAAQAAAADTLQAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAlkZXNjAAAA8AAAAHRyWFlaAAABZAAAABRnWFlaAAABeAAAABRiWFlaAAABjAAAABRyVFJDAAABoAAAAChnVFJDAAABoAAAAChiVFJDAAABoAAAACh3dHB0AAAByAAAABRjcHJ0AAAB3AAAADxtbHVjAAAAAAAAAAEAAAAMZW5VUwAAAFgAAAAcAHMAUgBHAEIA'
        ]);
        $response->assertStatus(422);
        $message = $response->json('message');
        $this->assertStringContainsString('不支持的ERP, 请联系客服', $message);
    }
}
