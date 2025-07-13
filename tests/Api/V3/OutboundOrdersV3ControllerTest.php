<?php

namespace Tests\Api\V3;

use App\BackendTask;
use App\BulkOutboundOrder;
use App\Commodity;
use App\Models\OutboundOrderLogistics;
use App\Models\WarehouseShippingChannel;
use App\OrderAddress;
use App\OrderItem;
use App\OutboundOrder;
use App\OutboundOrderDeliveryBox;
use App\PackingMaterial;
use App\Services\Business\BackendTask\BTaskOutboundOrdersConfirm;
use App\User;
use Database\Seeders\TestingSeeder;
use Database\Seeders\UsersERPNamesSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\FeatureTestCase;

// @codingStandardsIgnoreStart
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
        $this->user->erp_names = UsersERPNamesSeeder::userERPList('testing')['80000'];
        $this->user->save();
    }

    /**
     * @group v322
     * @group outbound
     * @group osm
     * 查询物流
     */
    public function testGetTrackStatus()
    {
        //不支持客户 80000 未开通该ERP, 请联系客服
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('GET', 'api/v3/shipping-channels/tracking-info?' . http_build_query([
            'shippingChannelKey' => 'ZIPTO_EXP',
            'multiTrackingNumbers' => '123456789',
            'erpName' => 'test'
            ]));
        $response->assertStatus(400);
        $resMessage = $response->json('message');
        $this->assertStringContainsString('客户 80000 未开通该ERP, 请联系客服', $resMessage);
        $channelKeys = ['DHL_EC_EXP', 'DHL_EC_MAX', 'ZIPTO_EXP', 'ZIPTO_EXP_PLUS'];
        $trackId = "9274890240789715724706";
        $outbound = factory(OutboundOrder::class)->create([
            "tracking_no" => $trackId
        ]);
        // 创建物流信息
        factory(OutboundOrderLogistics::class)->create(['orderable_id' => $outbound->id]);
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
                "api/v3/shipping-channels/tracking-info?" . http_build_query([
                    'shippingChannelKey' => $val,
                    'multiTrackingNumbers' => $trackId,
                    'erpName' => 'Other'
                ])
            );
            $response->assertStatus(200);
        }
    }

    /**
     * User: Yan
     * DateTime: 2024/12/10
     * @return void
     * @group v3
     * @group outbound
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
            'reference_1' => '123456789',
            'delivery_info' => '在途',
        ]);
        //订单改为在途
        $order->update(['state' => 'finished']);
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
            'erpName' => 'Other',
            'warehouseId' => $order->warehouse_id,
            'createdAtDateRange' => $order->created_at->toDateString() . ' - ' . $order->created_at->toDateString(),
            'multiOrderIds' => $order->orderId,
            'multiErpOrderIds' => $order->erp_order_id,
            'isCustomChannel' => true,
            'orderType' => OutboundOrder::TYPE_OUTBOUND_ORDER,
            'multiBarCodeOrSKU' => $commodity->SKU,
            'shippingChannelKey' => $order->shipping_channel_key,
            // @whj-notice item_count 正常更新后，这里再打开
//            'isMultiOrder' => false,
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
        $order->custom_channel = 1;
        $order->save();
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->get(route('api.v3.outboundOrders.index', [
            'erpName' => 'Other',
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
            'erpName' => 'Other',
            'createdAtDateRange' => $order->created_at->toDateString() . ' - ' . $order->created_at->addMonths(4)->toDateString(),
        ]));

        $message = $response->json('message');
        $this->assertStringContainsString('查询时间范围不能超过三个月', $message);

        //错误状态查询
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->get(route('api.v3.outboundOrders.index', [
            'erpName' => 'Other',
            'currentState' => 'confirmed'
        ]));
        $response->assertStatus(400);

        //查询不到订单
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->get(route('api.v3.outboundOrders.index', [
            'erpName' => 'Other',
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
        $response->assertStatus(400);
        //\u4e0d\u652f\u6301\u7684ERP,\u8bf7\u8054\u7cfb\u5ba2\u670d
        $message = $response->json('message');
        $this->assertStringContainsString('客户 80000 未开通该ERP, 请联系客服', $message);

        //创建一个大宗订单
        $bulkOrder = factory(BulkOutboundOrder::class)->create([
            'user_id' => $this->user->id,
            'warehouse_id' => 1,
            'order_type' => BulkOutboundOrder::TYPE_TRANSFER
        ]);
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->get(route('api.v3.outboundOrders.index', [
            'erpName' => 'Other',
            'warehouseId' => $bulkOrder->warehouse_id,
            'OrderType' => BulkOutboundOrder::TYPE_TRANSFER,
        ]));
        $response->assertStatus(200);
        $resData = $response->json('data.data');
        // 获取第一条订单数据
        $order = $resData[0];
        // 断言订单的基本结构
        $this->assertArrayHasKey('id', $order);
        $this->assertArrayHasKey('orderId', $order);
        $this->assertArrayHasKey('shipping_channel_key', $order);
        $this->assertArrayHasKey('tracking_no', $order);
        $this->assertArrayHasKey('show_state', $order);
        $this->assertArrayHasKey('width', $order);
        $this->assertArrayHasKey('length', $order);
        $this->assertArrayHasKey('height', $order);
        $this->assertArrayHasKey('package_type', $order);
        $this->assertArrayHasKey('entry_id', $order);
        $this->assertArrayHasKey('state', $order);
        $this->assertArrayHasKey('type', $order);
        $this->assertArrayHasKey('user_id', $order);
        $this->assertArrayHasKey('user', $order);
        $this->assertArrayHasKey('price_table', $order);
        $this->assertArrayHasKey('references', $order);
        $this->assertArrayHasKey('prices_table', $order);
        $this->assertArrayHasKey('items', $order);
        $this->assertArrayHasKey('actions', $order);
        $this->assertArrayHasKey('user', $order);
        $this->assertEquals($bulkOrder->orderId, $resData[0]['orderId']);
    }

    /**
     * @group v3
     * 出库单列表 limit 最大值为 100
     */
    public function testIndexLimit()
    {
        //limit 大于 100
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->get(route('api.v3.outboundOrders.index', ['limit' => 101]));
        $response->assertStatus(400);
    }

    /**
     * User: Yan
     * DateTime: 2024/12/10
     * @return void
     * @group v3
     * @group outbound
     * 查询出库单详情
     */
    public function testShow()
    {
        $order = $this->prepareData();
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
            'erpName' => 'Other',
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
        $response->assertStatus(400);
        $message = $response->json('message');
        $this->assertStringContainsString('客户 80000 未开通该ERP, 请联系客服', $message);
        $order = factory(BulkOutboundOrder::class)->create([
            'user_id'      => $this->user->id,
            'warehouse_id' => 1,
            'erp_order_id' => $this->faker->randomNumber(8),
            'erp_name'     => User::ERP_DIANXIAOMI,
            'custom_channel'     => 0,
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
            'erpName' => 'Other',
        ]);
        $response->assertStatus(200);
        $data = $response->json();
        // 确保返回的数据包含
        $this->assertArrayHasKey('data', $data);
        $this->assertArrayHasKey('meta', $data);
        $this->assertArrayHasKey('order', $data['data']);
        $order = $data['data']['order'];
        // 断言订单结构的关键字段
        $this->assertArrayHasKey('id', $order);
        $this->assertArrayHasKey('orderId', $order);
        $this->assertArrayHasKey('state', $order);
        $this->assertArrayHasKey('user_id', $order);
        $this->assertArrayHasKey('items', $order);
        $this->assertArrayHasKey('ship_to', $order);
        $this->assertArrayHasKey('user', $order);
        // 确保 items 数组不为空
        $this->assertIsArray($order['items']);
        $this->assertNotEmpty($order['items']);
        // 检查第一个 item 结构
        $firstItem = $order['items'][0];
        $this->assertArrayHasKey('id', $firstItem);
        $this->assertArrayHasKey('count', $firstItem);
        $this->assertArrayHasKey('commodity', $firstItem);
        // 断言 commodity 结构
        $commodity = $firstItem['commodity'];
        $this->assertArrayHasKey('SKU', $commodity);
        $this->assertArrayHasKey('declareEnglishName', $commodity);
        $this->assertArrayHasKey('declareValue', $commodity);
        $this->assertArrayHasKey('weight', $commodity);
        $this->assertArrayHasKey('length', $commodity);
        $this->assertArrayHasKey('width', $commodity);
        $this->assertArrayHasKey('height', $commodity);
        // 断言 ship_to 结构
        $shipTo = $order['ship_to'];
        $this->assertArrayHasKey('country', $shipTo);
        $this->assertArrayHasKey('contact_name', $shipTo);
        $this->assertArrayHasKey('city', $shipTo);
        $this->assertArrayHasKey('state', $shipTo);
        $this->assertArrayHasKey('postal_code', $shipTo);
        // 断言 user 结构
        $user = $order['user'];
        $this->assertArrayHasKey('id', $user);
        $this->assertArrayHasKey('username', $user);
        $this->assertArrayHasKey('email', $user);
        $this->assertArrayHasKey('balance', $user);
    }

    /**
     * @return void
     * 查询大宗出库单
     * @group v3
     * @group outbound
     */
    public function testBulkShow()
    {
        //创建一个bulk订单
        $outboundOrder = factory(BulkOutboundOrder::class)->create([
            'user_id' => $this->user->id,
            'warehouse_id' => 1,
            'order_type' => BulkOutboundOrder::TYPE_CUSTOMER_LABEL, // 三方面单
        ]);
        $bulkCommodity = factory(Commodity::class)->create([
            'user_id' => $outboundOrder->user_id,
            'weight' => 10,
            'length' => 10,
            'width' => 10,
            'height' => 10,
        ]);
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('GET', 'api/v3/outbound-orders/' . $outboundOrder->orderId, [
            'erpName' => 'Other',
        ]);
        $response->assertStatus(200);
    }

    /**
     * User: Yan
     * @group v3
     * @group outbound
     * 查询ERP出库单详情
     */
    public function testErpShow()
    {
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('GET', 'api/v3/outbound-orders/erp/' . 1, [
            'erpName' => 'Other',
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
     * @group v33
     * @group outbound
     * 创建出库单
     * @group outboundOrdersStore
     */
    public function testOutboundOrdersStore()
    {
        $commodity = factory(Commodity::class)->create([
            'weight' => 1,
            'length' => 1,
            'width' => 1,
            'height' => 1,
            'user_id' => $this->user->id
        ]);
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
                    'count' => 1
                ],
            ],
            'shippingChannelKey' => 'ZIPTO_HD_LTL',
            'isSigcon' => false,
            // 随机生成 字符串
            'refNo' => (string)$this->faker->randomNumber(8),
            'shopName' => '店铺name',
            'remark' => '备注',
            'packageType' => 'custom',
            'erpName' => 'Other',
            'orderType' => 'outbound_order',
            'erpOrderId' => 'O' . $this->faker->randomNumber(8),
            'warehouseId' => 1,
        ];

        $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->postJson(
            route('api.v3.outboundOrders.store'),
            $orderData
        )->assertStatus(422) //请选择其他渠道
        ->assertSee('\u6e20\u9053ZIPTO_HD_LTL\u4e0d\u53ef\u7528 \u8bf7\u9009\u62e9\u5176\u4ed6\u6e20\u9053');
        factory(PackingMaterial::class)->create(['barcode' => 'PAK_PAD']);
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
        $orderData['erpName'] = 'Other1';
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
        $response->assertStatus(400);
        $message = $response->json('message');
        $this->assertStringContainsString('客户 80000 未开通该ERP, 请联系客服', $message);
        //错误的渠道shippingChannelKey
        $orderData['erpName'] = 'Other';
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
     * 验证店小秘 DXM 的 ERP 出库单，上传文件的内容为 URL 走改写层 转为 BASE64
     * @group outboundOrdersStore
     */
    public function testOutboundOrdersStoreBase64Test()
    {
        $commodity = factory(Commodity::class)->create(['user_id' => $this->user->id]);
        $orderData = [
            'items'                =>
                [
                    [
                        'commodityId' => $commodity->id,
                        'count'       => 1
                    ]
                ],

            "labelImageFileBase64" => 'https://cdn-assets.iannil.net/images/VyBfFbzjgccU4bXFpWjxqjnCnDaP3qSDCkBO8gGo.jpeg',
            "trackingNumber"       => "123456789",
            "packageType"          => "plastic",
            'reference1' => '987654321',
            'warehouseId'          => 1,
            'erpName'              => 'DXM',
            'orderType'            => 'customer_label',
            'erpOrderId' => 'O' . $this->faker->randomNumber(8),
            'packingSlipFileBase64' => 'https://cdn-assets.iannil.net/images/VyBfFbzjgccU4bXFpWjxqjnCnDaP3qSDCkBO8gGo.jpeg'
        ];
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('POST', 'api/v3/outbound-orders', $orderData);
        $response->assertStatus(200);
    }

    /**
     * @return void
     * @group v3
     * @group outbound22
     * /api/v3/outbound-orders
     * 创建平台自提（上传）单
     * @group v232
     */
    public function testCustomerLabel()
    {
        $commodity = factory(Commodity::class)->create(['user_id' => $this->user->id]);
        $orderData = [
            'items'                =>
                [
                    [
                        'commodityId' => $commodity->id,
                        'count'       => 1
                    ]
                ],
            "labelImageFileBase64" => base64_encode(file_get_contents(base_path('tests/files/test.png'))),
            "trackingNumber"       => "123456789",
            "packageType"          => "plastic",
            'reference1' => '987654321',
            'warehouseId'          => 1,
            'erpName'              => 'Other',
            'orderType'            => 'customer_label',
            'erpOrderId' => 'O' . $this->faker->randomNumber(8),
            'packingSlipFileBase64' => base64_encode(file_get_contents(base_path('tests/files/test.png')))
        ];
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('POST', 'api/v3/outbound-orders', $orderData);
        $response->assertStatus(200);
        // 断言 packing slip url 被正确写入
        $order = BulkOutboundOrder::query()->latest('id')->first();
        $this->assertNotEmpty($order->packing_slip_url);
        // 检验有一个异步确认的任务
        // 并且确认订单状态为 waiting_for_sort ,  因为测试环境会同步执行 job
        $this->assertEquals(BulkOutboundOrder::STATE_WAITING_FOR_SORT, $order->state);
        $this->assertNotNull(
            BackendTask::where('user_id', $this->user->id)
                ->where('type', 'outbound_orders_confirm')
                ->first()
        );
        //不传erp
        $orderData['erpName'] = '';
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->postJson(
            route('api.v3.outboundOrders.store'),
            $orderData
        );
        $response->assertStatus(400);
        //错误的erp
        $orderData['erpName'] = 'test';
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->postJson(
            route('api.v3.outboundOrders.store'),
            $orderData
        );
        $response->assertStatus(400);
        $message = $response->json('message');
        $this->assertStringContainsString('客户 80000 未开通该ERP, 请联系客服', $message);
    }

    /**
     * api.v3.outboundOrders.storeBillToThird
     * 创建出库单-第三方账单
     * @group v3
     * @group outbound22
     */
    public function testBillToThird()
    {
        $commodity = factory(Commodity::class)->create(['user_id' => $this->user->id]);
        $orderData = [
            'items'       => [
                [
                    'commodityId' => $commodity->id,
                    'count'       => 1
                ]
            ],
            'packageType' => 'custom',
            'formData'    => [
                'shipFrom'           => [
                    'contactName' => 'fahuoxin',
                    'phone'       => 'dianhua'
                ],
                'reference_1'        => 'C1',
                'reference_2'        => 'C2',
                'shippingChannelKey' => 'UPS_GRD',
                'billThirdParty'     => [
                    'billThirdPartyAccount'    => 'zhanghao',
                    'billThirdPartyPostalCode' => 'youbian'
                ],
                'shipTo'             => [
                    'contactName' => 'zs',
                    'phone'       => '13111111111',
                    'email'       => "12@qq.com",
                    'street1'     => '1111',
                    'street2'     => '22222',
                    'country'     => 'US',
                    'state'       => 'NJ',
                    'city'        => 'PARAMUS',
                    'postalCode'  => '60632'
                ],
            ],
            'warehouseId' => 1,
            'erpName' => 'Other',
            'orderType' => 'bill_to_third',
            'isTransport' => true,
            'erpOrderId' => 'O' . $this->faker->randomNumber(8),
            'packingSlipFileBase64' => base64_encode(file_get_contents(base_path('tests/files/test.png')))
        ];
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('POST', 'api/v3/outbound-orders', $orderData);
        $response->assertStatus(422);//为了断言： 订单获取label失败， 服务不可用，请联系物流渠道
        //错误的erp
        $orderData['erpName'] = 'test';
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->postJson(
            route('api.v3.outboundOrders.store'),
            $orderData
        );
        $response->assertStatus(400);
        $message = $response->json('message');
        $this->assertStringContainsString('客户 80000 未开通该ERP, 请联系客服', $message);
    }

    /**
     * @return void
     * 取消订单
     * @group v3
     * @group outbound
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
            'erpName' => 'Other',
        ]);
        $response->assertStatus(200);
        //查询出库单是否存在
        $selectCount = OutboundOrder::query()->where('orderId', $outboundOrder->orderId)->count();
        $this->assertEquals(0, $selectCount);
        //'订单不存在: ' . $orderId
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('DELETE', 'api/v3/outbound-orders/' . 3333, [
            'erpName' => 'Other',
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
        $response->assertStatus(400);
    }

    /**
     * User: Yan
     * DateTime: 2024/12/17
     * 运费计算
     * @group v3
     * @group outbound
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
            'erpName' => 'Other',
        ]);
        $response->assertStatus(200);
        //客户 80000 未开通该ERP, 请联系客服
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
        $response->assertStatus(400);
        $responseData = json_decode($response->content(), true);
        $this->assertEquals('客户 80000 未开通该ERP, 请联系客服', $responseData['message']);
    }

    /**
     * User: Yan
     * @return void
     * @group v3
     * 更新物流信息
     * @group outbound
     * @group v3
     */
    public function testUpdateTracking()
    {
        $order = factory(BulkOutboundOrder::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
            'order_type' => BulkOutboundOrder::TYPE_TRANSFER
        ]);
        $box = factory(OutboundOrderDeliveryBox::class)->create([
            'order_id' => $order->id,
            'tracking_no' => '123456789',
        ]);

        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('PUT', '/api/v3/outbound-orders/update-tracking/' . $box->tracking_no, [
            'erpName' => 'Other',
            'labelImageFileBase64' => 'data:image/jpeg;base64,/9j/4AAQSkZJRgABAQAAAQABAAD/4gIoSUNDX1BST0ZJTEUAAQEAAAIYAAAAAAIQAABtbnRyUkdCIFhZWiAAAAAAAAAAAAAAAABhY3NwAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAQAA9tYAAQAAAADTLQAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAlkZXNjAAAA8AAAAHRyWFlaAAABZAAAABRnWFlaAAABeAAAABRiWFlaAAABjAAAABRyVFJDAAABoAAAAChnVFJDAAABoAAAAChiVFJDAAABoAAAACh3dHB0AAAByAAAABRjcHJ0AAAB3AAAADxtbHVjAAAAAAAAAAEAAAAMZW5VUwAAAFgAAAAcAHMAUgBHAEIAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAFhZWiAAAAAAAABvogAAOPUAAAOQWFlaIAAAAAAAAGKZAAC3hQAAGNpYWVogAAAAAAAAJKAAAA',
            'packingSlipFileBase64' => 'data:image/jpeg;base64,/9j/4AAQSkZJRgABAQAAAQABAAD/4gIoSUNDX1BST0ZJTEUAAQEAAAIYAAAAAAIQAABtbnRyUkdCIFhZWiAAAAAAAAAAAAAAAABhY3NwAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAQAA9tYAAQAAAADTLQAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAlkZXNjAAAA8AAAAHRyWFlaAAABZAAAABRnWFlaAAABeAAAABRiWFlaAAABjAAAABRyVFJDAAABoAAAAChnVFJDAAABoAAAAChiVFJDAAABoAAAACh3dHB0AAAByAAAABRjcHJ0AAAB3AAAADxtbHVjAAAAAAAAAAEAAAAMZW5VUwAAAFgAAAAcAHMAUgBHAEIAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAFhZWiAAAAAAAABvogAAOPUAAAOQWFlaIAAAAAAAAGKZAAC3hQAAGNpYWVogAAAAAAAAJKAAAA',
        ]);
        $response->assertStatus(200);

        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('PUT', '/api/v3/outbound-orders/update-tracking/' . 123123, [
            'erpName' => 'Other',
            'labelImageFileBase64' => 'data:image/jpeg;base64,/9j/4AAQSkZJRgABAQAAAQABAAD/4gIoSUNDX1BST0ZJTEUAAQEAAAIYAAAAAAIQAABtbnRyUkdCIFhZWiAAAAAAAAAAAAAAAABhY3NwAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAQAA9tYAAQAAAADTLQAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAlkZXNjAAAA8AAAAHRyWFlaAAABZAAAABRnWFlaAAABeAAAABRiWFlaAAABjAAAABRyVFJDAAABoAAAAChnVFJDAAABoAAAAChiVFJDAAABoAAAACh3dHB0AAAByAAAABRjcHJ0AAAB3AAAADxtbHVjAAAAAAAAAAEAAAAMZW5VUwAAAFgAAAAcAHMAUgBHAEIAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAFhZWiAAAAAAAABvogAAOPUAAAOQWFlaIAAAAAAAAGKZAAC3hQAAGNpYWVogAAAAAAAAJKAAAA',
            'packingSlipFileBase64' => 'data:image/jpeg;base64,/9j/4AAQSkZJRgABAQAAAQABAAD/4gIoSUNDX1BST0ZJTEUAAQEAAAIYAAAAAAIQAABtbnRyUkdCIFhZWiAAAAAAAAAAAAAAAABhY3NwAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAQAA9tYAAQAAAADTLQAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAlkZXNjAAAA8AAAAHRyWFlaAAABZAAAABRnWFlaAAABeAAAABRiWFlaAAABjAAAABRyVFJDAAABoAAAAChnVFJDAAABoAAAAChiVFJDAAABoAAAACh3dHB0AAAByAAAABRjcHJ0AAAB3AAAADxtbHVjAAAAAAAAAAEAAAAMZW5VUwAAAFgAAAAcAHMAUgBHAEIAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAFhZWiAAAAAAAABvogAAOPUAAAOQWFlaIAAAAAAAAGKZAAC3hQAAGNpYWVogAAAAAAAAJKAAAA',
        ]);
        //找不到订单(Box)，请重新确认Tracking
        $response->assertStatus(422);
        $message = $response->json('message');
        $this->assertStringContainsString('找不到订单，请重新确认Tracking', $message);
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
        $response->assertStatus(400);
        $message = $response->json('message');
        $this->assertStringContainsString('客户 80000 未开通该ERP, 请联系客服', $message);
    }


    /**
     * 查询出库单列表一件代发 - 已删除的订单 state=deleted
     * User: Yan
     * @group v301
     */
    public function testIndexDeleted()
    {
        // 1. 创建订单
        $commodity = factory(Commodity::class)->create([
            'weight' => 1,
            'length' => 1,
            'width' => 1,
            'height' => 1,
            'user_id' => $this->user->id
        ]);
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
                    'count' => 1
                ],
            ],
            'shippingChannelKey' => 'ZIPTO_EXP',
            'isSigcon' => false,
            'refNo' => 'can-123123',
            'shopName' => '店铺name',
            'remark' => '备注',
            'packageType' => 'custom',
            'erpName' => 'Other',
            'orderType' => 'outbound_order',
            'erpOrderId' => 'O' . $this->faker->randomNumber(8),
            'warehouseId' => 1,
        ];
        factory(PackingMaterial::class)->create(['barcode' => 'PAK_PAD']);
        factory(WarehouseShippingChannel::class)->create([
            'warehouse_id' => 1,
            'channel_key' => $orderData['shippingChannelKey'],
            'status' => WarehouseShippingChannel::STATUS_ACTIVE,
        ]);
        $responseOrder = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->postJson(
            route('api.v3.outboundOrders.store'),
            $orderData
        );
        $responseOrder->assertStatus(200);
        // 2. 删除订单｜ 取消订单
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('DELETE', 'api/v3/outbound-orders/' . $responseOrder->json('data.orderId'), [
            'erpName' => 'Other',
        ]);
        $response->assertStatus(200);
        // 3. 确定列表中这个订单的状态是 deleted
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('GET', 'api/v3/outbound-orders', [
            'erpName' => 'Other',
            'currentState' => 'deleted',
            'multiOrderIds' => $responseOrder->json('data.orderId'),
        ]);
        $response->assertStatus(200);
        $response->assertJsonFragment([
            'state' => 'deleted'
        ]);
        // 4. 确定查询详情的状态是 deleted
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('GET', 'api/v3/outbound-orders/' . $responseOrder->json('data.orderId'), [
            'erpName' => 'Other',
        ]);
        $response->assertStatus(200);
        $this->assertEquals('deleted', $response->json('data.order.state'));
        $this->assertEquals($responseOrder->json('data.orderId'), $response->json('data.order.orderId'));
    }

    /**
     * 查询出库单列表三方上传 - 已删除的订单 state=deleted
     * User: Yan
     * @group v3
     */
    public function testIndexDeletedBulk()
    {
        // 1. 创建订单
        $commodity = factory(Commodity::class)->create([
            'weight' => 1,
            'length' => 1,
            'width' => 1,
            'height' => 1,
            'user_id' => $this->user->id
        ]);
        $orderData = [
            'items'                =>
                [
                    [
                        'commodityId' => $commodity->id,
                        'count'       => 1
                    ]
                ],
            "labelImageFileBase64" => base64_encode(file_get_contents(base_path('tests/files/test.png'))),
            "trackingNumber"       => "123456789",
            "packageType"          => "plastic",
            'reference1' => '987654321',
            'warehouseId'          => 1,
            'erpName'              => 'Other',
            'orderType'            => 'customer_label',
            'erpOrderId' => 'O' . $this->faker->randomNumber(8),
        ];
        factory(PackingMaterial::class)->create(['barcode' => 'PAK_PAD']);
        $responseOrder = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->postJson(
            route('api.v3.outboundOrders.store'),
            $orderData
        );
        $responseOrder->assertStatus(200);
        // 2. 删除订单｜ 取消订单
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('DELETE', 'api/v3/outbound-orders/' . $responseOrder->json('data.orderId'), [
            'erpName' => User::ERP_DIANXIAOMI,
        ]);
        $response->assertStatus(200);
        // 3. 确定列表中这个订单的状态是 deleted
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('GET', '/api/v3/outbound-orders', [
            'erpName' => User::ERP_DIANXIAOMI,
            'currentState' => 'deleted',
            'multiOrderIds' => $responseOrder->json('data.orderId'),
        ]);
        $response->assertStatus(200);
        $response->assertJsonFragment([
            'state' => 'deleted'
        ]);
        // 4. 确定查询详情的状态是 deleted
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('GET', '/api/v3/outbound-orders/' . $responseOrder->json('data.orderId'), [
            'erpName' => User::ERP_DIANXIAOMI,
        ]);
        $response->assertStatus(200);
        $this->assertEquals('deleted', $response->json('data.order.state'));
        $this->assertEquals($responseOrder->json('data.orderId'), $response->json('data.order.orderId'));
    }

    /**
     * test 创建出库单-三方上传 - 错误的 base64
     * @group v3
     */
    public function testCreateOutboundOrderErrorBase64()
    {
        // 1. 创建订单
        $commodity = factory(Commodity::class)->create([
            'weight' => 1,
            'length' => 1,
            'width' => 1,
            'height' => 1,
            'user_id' => $this->user->id
        ]);
        $orderData = [
            'items'                =>
                [
                    [
                        'commodityId' => $commodity->id,
                        'count'       => 1
                    ]
                ],
            "labelImageFileBase64" => '123123123',
            "trackingNumber"       => "123456789",
            "packageType"          => "plastic",
            'reference1' => '987654321',
            'warehouseId'          => 1,
            'erpName'              => 'Other',
            'orderType'            => 'customer_label',
            'erpOrderId' => 'O' . $this->faker->randomNumber(8),
        ];
        factory(PackingMaterial::class)->create(['barcode' => 'PAK_PAD']);
        $responseOrder = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->postJson(
            route('api.v3.outboundOrders.store'),
            $orderData
        );
        $responseOrder->assertStatus(400);
        $message = $responseOrder->json('message');
        $this->assertStringContainsString('标签图片必须是 jpg、jpeg、gif、bmp、png 或 pdf 文件的合法 Base64 编码', $message);
    }

    /**
     * v3 - 批量确认出库单
     * @group v32
     */
    public function testSpreadBatchConfirm()
    {
        $getSpecificFunc = function () {
            $address = factory(OrderAddress::class)->make();
            $outboundOrder = factory(OutboundOrder::class)
                ->create([
                    'user_id' => 80000, 'warehouse_id' => 1, 'shipping_channel_key' => 'PAC_SS',
                    'label_image_url' => 'http://baidu.com'
                ]);
            $outboundOrder->state = OutboundOrder::STATE_DRAFT;
            $outboundOrder->save();
            $outboundOrder->shipTo()->save($address);
            return $outboundOrder;
        };
        $outboundOrder = $getSpecificFunc();
        $outboundOrderTwo = $getSpecificFunc();
        $specificIds = [$outboundOrder->id, $outboundOrderTwo->id];
        $callbackFuncs = [
            function () {
            },
        ];
        $callbackFuncs[] = function () {
            $address = factory(OrderAddress::class)->make();
            $outboundOrder = factory(OutboundOrder::class)->create([
                'user_id' => 80000,
                'warehouse_id' => 1,
                'state' => 'draft',
                'created_at' => '2023-04-02 18:00:00',
                'shipping_channel_key' => 'PAC_SS',
                'label_image_url' => 'http://baidu.com'
            ]);
            $outboundOrder->shipTo()->save($address);
        };
        $callbackFuncs[] = function () {
            $address = factory(OrderAddress::class)->make();
            $outboundOrder = factory(OutboundOrder::class)->create([
                'user_id' => 80000,
                'warehouse_id' => 1,
                'state' => 'draft',
                'shipping_channel_key' => 'PAC_SS',
                'label_image_url' => 'http://baidu.com'
            ]);
            $outboundOrder->shipTo()->save($address);
        };
        $callbackFuncs[] = function () {
            $address = factory(OrderAddress::class)->make();
            $outboundOrder2 = factory(OutboundOrder::class)->create([
                'user_id' => 80000,
                'warehouse_id' => 1,
                'state' => 'draft',
                'created_at' => '2023-04-17 18:00:00',
                'shop_name' => '杨如鹏',
                'shipping_channel_key' => 'PAC_SS',
                'label_image_url' => 'http://baidu.com'
            ]);
            $outboundOrder2->shipTo()->save($address);
        };
        $bodyList = array(
            0 =>
                array(
                    'erpName' => 'Other',
                    'preCheck' => true,
                    'ids' => $specificIds,
                ),
            1 =>
                array(
                    'erpName' => 'Other',
                    'preCheck' => false,
                    'currentState' => 'draft',
                    'createdAtDateRange' => '2023-04-02 - 2023-04-02',
                ),
            2 =>
                array(
                    'erpName' => 'Other',
                    'preCheck' => false,
                    'currentState' => 'draft',
                ),
            3 =>
                array(
                    'erpName' => 'Other',
                    'preCheck' => false,
                    'currentState' => 'draft',
                    'createdAtDateRange' => '2023-04-17 - 2023-04-18',
                    'queryShopName' => '杨如鹏',
                )
        );
        foreach ($bodyList as $k => $body) {
            if (isset($callbackFuncs[$k])) {
                $callbackFuncs[$k]();
            }
            /**
             * url = /home/outbound-orders/spread-batch-confirm
             * method = PATCH
             * body = [{"specificIds":[482714542825148416,482714542825148416]},{"preCheck":false,"currentState":"draft","queryDateRange":"2023-04-02 - 2023-04-02"},{"preCheck":false,"currentState":"draft"},{"preCheck":false,"currentState":"draft","queryDateRange":"2023-04-17 - 2023-04-17","queryShopName":"\u6768\u5982\u9e4f"}]
             */
            $response = $this->withHeaders([
                'Authorization' => 'Bearer ' . $this->user->api_token
            ])->json('POST', '/api/v3/outbound-orders/batch-confirm', $body);
            $response->assertStatus(200);
        }
    }

    /**
     * test 预检超过最大目标数
     * @group v3
     */
    public function testSpreadBatchConfirmMaxTargetsNum()
    {
        $serviceClass = BTaskOutboundOrdersConfirm::class;
        $serviceClass::$maxTargetsNum = 1;
        $getSpecificFunc = function () {
            $address = factory(OrderAddress::class)->make();
            $outboundOrder = factory(OutboundOrder::class)
                ->create([
                    'user_id' => 80000, 'warehouse_id' => 1, 'shipping_channel_key' => 'PAC_SS',
                    'label_image_url' => 'http://baidu.com'
                ]);
            $outboundOrder->state = OutboundOrder::STATE_DRAFT;
            $outboundOrder->save();
            $outboundOrder->shipTo()->save($address);
            return $outboundOrder;
        };
        $outboundOrder = $getSpecificFunc();
        $outboundOrderTwo = $getSpecificFunc();
        $outboundOrderTwos = $getSpecificFunc();
        $specificIds = [$outboundOrder->id, $outboundOrderTwo->id, $outboundOrderTwos->id];
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('POST', '/api/v3/outbound-orders/batch-confirm', [
            'erpName' => 'Other',
            'specificIds' => $specificIds,
        ]);
        //当前可执行的标的数目为3，数目过大，请缩小筛选范围。
        $message = $response->json('message');
        $this->assertStringContainsString('当前可执行的标的数目为3，数目过大，请缩小筛选范围', $message);
    }

    /**
     * test - 查询批量确认任务详情 - 没找到订单
     * @group v3
     */
    public function testBatchConfirmTaskNotFound()
    {
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('GET', '/api/v3/outbound-orders/batch-confirm-task/123123123', [
            'erpName' => 'Other',
        ]);
        //没有找到订单
        $response->assertStatus(422);
        $message = $response->json('message');
        $this->assertStringContainsString('找不到该任务', $message);
    }

    /**
     * test - 查询批量确认任务详情
     * @group v123123
     */
    public function testBatchConfirmTask()
    {
        $getSpecificFunc = function () {
            $address = factory(OrderAddress::class)->make();
            $outboundOrder = factory(OutboundOrder::class)
                ->create([
                    'user_id' => 80000, 'warehouse_id' => 1, 'shipping_channel_key' => 'PAC_SS',
                    'label_image_url' => 'http://baidu.com'
                ]);
            $outboundOrder->state = OutboundOrder::STATE_DRAFT;
            $outboundOrder->save();
            $outboundOrder->shipTo()->save($address);
            return $outboundOrder;
        };
        $outboundOrder = $getSpecificFunc();
        $outboundOrderTwo = $getSpecificFunc();
        $specificIds = [$outboundOrder->id, $outboundOrderTwo->id];
        // 保证backend-task 没有占用的
        BackendTask::query()
            ->where('type', 'outbound_orders_confirm')
            ->update(['status' => BackendTask::STATUS_FAILED]);
        $serviceClass = BTaskOutboundOrdersConfirm::class;
        $serviceClass::$maxTargetsNum = 1000;
        // 1. 创建批量确认任务
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('POST', '/api/v3/outbound-orders/batch-confirm', [
            'erpName' => 'Other',
            'specificIds' => $specificIds,
        ]);
        $responseData = $response->json('data');
        // 2. 查询批量确认任务详情
        $responseTask = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('GET', '/api/v3/outbound-orders/batch-confirm-task/' . $responseData['taskIds'][0], [
            'erpName' => 'Other',
        ]);
        $responseTask->assertStatus(200);
    }
}
// @codingStandardsIgnoreEnd
