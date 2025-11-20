<?php

namespace Http\Controllers\Home;

use App\Commodity;
use App\Helper;
use App\InboundOrder;
use App\InboundOrderBox;
use App\InboundOrderBoxItem;
use App\OrderAddress;
use App\OrderItem;
use App\OutboundOrder;
use App\User;
use App\Warehouse;
use App\WarehouseStorage;
use App\WarehouseStorageBox;
use App\WarehouseStorageBoxCommodity;
use Database\Seeders\TestingSeeder;
use Tests\old\FeatureTestCase;
use Tests\old\Traits\SignIn;

// @codingStandardsIgnoreStart
class OutboundOrdersControllerTest extends FeatureTestCase
{
    private $user = null;
    private $warehouse = null;
    private $commodity = null;
    private $customLabelFormData = null;

    // 方便登陆
    use SignIn;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $user = factory(User::class)->make(['balance' => 100, 'credit' => 100, 'confirmed_clause' => true, 'email_verify' => 1]);
        $this->mockUserPanel($user->getAttributes());
        $user->save();
        $this->user = $user;
        $this->commodity = factory(Commodity::class)->create(['user_id' => $this->user->id]);
        $this->warehouse = Warehouse::first();

        // 初始化 customer_label 订单表单数据
        $this->customLabelFormData = [
            'items' => [
                [
                    'id' => $this->commodity->id,
                    'count' => 1,
                ],
            ],
            'label_image_url' => 'https://cdn-assets.iannil.net/label-of-pdfs/2023/11/label-of-pdfs-7295-B800002311150002.pdf',
            'tracking_no' => date('YmdHis') . rand(1, 1000),
            'packing_slip_url' => 'packing_slip_url.pdf',
            'ship_to' => [
                'contact_name' => 'Test Contact',
                'phone' => '1234567890',
                'email' => 'test@example.com',
                'street1' => '123 Test Street',
                'street2' => null,
                'country' => 'US',
                'state' => 'CA',
                'city' => 'Los Angeles',
                'postal_code' => '90210',
            ],
            'orderType' => OutboundOrder::TYPE_CUSTOMER_LABEL,
            'warehouseId' => $this->warehouse->id
        ];
    }

    /**
     * 参考号由模糊查询改为正常查询，测试一下
     * @test
     * @group zpc-0604-zpc
     */
    public function testIndexRefNoQuery(): void
    {
        $order = factory(OutboundOrder::class)->create([
            'warehouse_id' => 1,
            'ref_no' => 'zzz123zzz',
            'package_type' => 'package',
            'user_id' => 80000,
        ]);
        $order->ref_no = 'zzz123zzz';
        $order->save();

        $user = User::query()->where(['id' => 80000])->first();

        // 查询一下
        $url = route('home.outbound-orders.index', [
            'queryRefNo' => 'zzz123zzz',
        ]);
        $response = $this->signIn($user)->get($url);
        $response->assertStatus(200);
        $content = json_decode($response->content(), true);
        // 可以查询出来
        $this->assertEquals(1, $content['data']['total']);
        $this->assertEquals('zzz123zzz', $content['data']['data'][0]['ref_no']);

        // 在来个按照之前的模糊查询，应该是查不出来的
        $url = route('home.outbound-orders.index', [
            'queryRefNo' => 'zzz123',
        ]);
        $response = $this->signIn($user)->get($url);
        $response->assertStatus(200);
        $content = json_decode($response->content(), true);
        // 查不出来
        $this->assertEquals(0, $content['data']['total']);
    }

    /**
     * @test
     * @group zpc-0604
     * @return void
     */
    public function testIndexBatchQuery(): void
    {
        $arrData = [
            'commodity1' => factory(Commodity::class)->create([
                'SKU' => 'SKU_001',
                'barCode' => 'BARCODE_001',
                'user_id' => 80000,
            ]),
            'commodity2' => factory(Commodity::class)->create([
                'SKU' => 'SKU_002',
                'barCode' => 'BARCODE_002',
                'user_id' => 80000,
            ]),
        ];
        $arrOrderData = [
            'order1' => factory(OutboundOrder::class)->create([
                'user_id' => 80000,
                'warehouse_id' => 1,
            ]),
            'order2' => factory(OutboundOrder::class)->create([
                'user_id' => 80000,
                'warehouse_id' => 1,
            ]),
        ];
        $arrOrderItemsData = [
            'item1' => factory(OrderItem::class)->create([
                'orderable_id' => $arrOrderData['order1']->id,
                'orderable_type' => OutboundOrder::class,
                'commodity_id' => $arrData['commodity1']->id,
            ]),
            'item2' => factory(OrderItem::class)->create([
                'orderable_id' => $arrOrderData['order2']->id,
                'orderable_type' => OutboundOrder::class,
                'commodity_id' => $arrData['commodity2']->id,
            ]),
        ];

        // 进行登陆
        $user = User::query()->where(['id' => 80000])->first();
        $this->signIn($user);

        // 查询一个sku
        $response = $this->get('/home/outbound-orders?' . http_build_query([
                'SKU' => $arrData['commodity1']->SKU,
            ]));
        $content = json_decode($response->content(), true);
        $this->assertEquals(1, $content['data']['total']);

        // 批量查询SKU
        $response = $this->get('/home/outbound-orders?' . http_build_query([
                'SKU' => $arrData['commodity1']->SKU . ',' . $arrData['commodity2']->SKU,
            ]));
        $content = json_decode($response->content(), true);
        $this->assertEquals(2, $content['data']['total']);

        // 查询一个barCode
        $response = $this->get('/home/outbound-orders?' . http_build_query([
                'SKU' => $arrData['commodity1']->barCode,
            ]));
        $content = json_decode($response->content(), true);
        $this->assertEquals(1, $content['data']['total']);

        // 批量查询barCode
        $response = $this->get('/home/outbound-orders?' . http_build_query([
                'SKU' => $arrData['commodity1']->barCode . ',' . $arrData['commodity2']->barCode,
            ]));
        $content = json_decode($response->content(), true);
        $this->assertEquals(2, $content['data']['total']);
    }

        /**
     * 三方上传，client 应该能看到 label_image_url 字段
     * @group test32
     */
    public function testShowLabelImageUrlWhenCustomerLaber()
    {
        $this->withoutExceptionHandling();
        $labelUrl = '/some-label-image-url';
        $bulkOutboundOrder = factory(OutboundOrder::class)->create([
            'order_type' => OutboundOrder::TYPE_CUSTOMER_LABEL,
            'user_id' => $this->user->id,
            'label_image_url' => $labelUrl,
        ]);

        $this->signIn($this->user)
            ->get(route('home.outbound-orders.show', ['outbound_order' => $bulkOutboundOrder->id]))
            ->assertStatus(200)->assertSee(str_replace('/', '', $labelUrl));
    }

    /**
     * 非三方上传，client 应该【不能】看到 label_image_url 字段
     */
    public function testShowLabelImageUrlWhenNotCustomerLaber()
    {
        $this->withoutExceptionHandling();
        $labelUrl = '/some-label-image-url';
        $bulkOutboundOrder = factory(OutboundOrder::class)->create([
            'order_type' => OutboundOrder::TYPE_TRANSFER,
            'user_id' => $this->user->id,
            'label_image_url' => $labelUrl,
        ]);
        $testResponse = $this->signIn($this->user)
            ->get(route('home.outbound-orders.get-box-page-data', ['id' => $bulkOutboundOrder->id]));
        $testResponse
            ->assertStatus(200)->assertDontSee($labelUrl);
    }

    /**
     * transfer 订单创建/更新支持多条码*数量
     */
    public function testTransferOrderWithNewBarcode()
    {
        $formData = [
            // transfer
            'orderType' => $this->faker->randomElement(['transfer']),
            'isTransport' => false,
            'commodities' => [
                [
                    'count' => 2,
                    'id' => $this->commodity->id,
                    'newBarcodes' => [
                        [
                            'new_barcode' => '12345',
                            'count' => 1,
                        ],
                        [
                            'new_barcode' => '67890',
                            'count' => 100,
                        ],
                    ]
                ]
            ],
            'boxes' => [],
            'formData' => [
                'consigneeAddress' => [
                    'street1' => '4898 Forest Avenue',
                    'country' => '中国',
                    'city' => 'New York',
                    'postal_code' => '10011'
                ],
                'sub_box_type' => false
            ],
            "warehouseId" => $this->warehouse->id
        ];

        // 先校验下数量不一致，应当不能创建成功
        $response = $this->signIn($this->user)->postJson(route('home.outbound-orders.store'), $formData);
        $message = $response->json('message');
        $this->assertStringContainsString('新条码数量101与商品数量2不一致', $message);

        // 数量一致，应当能创建成功，且应当写入到了新的表里面
        $formData['commodities'][0]['newBarcodes'][1]['count'] = 1;
        $this->signIn($this->user)->postJson(route('home.outbound-orders.store'), $formData)->assertStatus(200);
        $order = OutboundOrder::latest('id')->first();
        $this->assertEquals($order->items->first()->newBarcodes->count(), 2);
        foreach ($order->items->first()->newBarcodes as $newBarcode) {
            $this->assertEquals($newBarcode->count, 1);
        }

        $formData['commodities'][0]['newBarcodes'] = [
            [
                'new_barcode' => '67890',
                'count' => 1,
            ],
            [
                'new_barcode' => '101112',
                'count' => 1,
            ],
        ];
        $this->signIn($this->user)->patchJson(
            route('home.outbound-orders.update', ['outbound_order' => $order->id]),
            $formData
        )->assertStatus(200);
        $this->assertEquals($order->refresh()->items->first()->newBarcodes->count(), 2);
        foreach ($order->items->first()->newBarcodes as $newBarcode) {
            $this->assertEquals($newBarcode->count, 1);
            $this->assertTrue(in_array($newBarcode->new_barcode, ['67890', '101112']));
        }

        // 读取这个订单，应当能看到 newBarcodes
        $response = $this->signIn($this->user)->getJson(route('home.outbound-orders.show', ['outbound_order' => $order->id]));
        $response->assertStatus(200);
        $this->assertArrayHasKey('new_barcodes', $response->json('data.order.items.0'));
        $this->assertCount(2, $response->json('data.order.items.0.new_barcodes'));

        $order->state = OutboundOrder::STATE_WAITING_FOR_SHIP;
        $order->save();
    }


    /**
     * transfer 总数量验证
     */
    public function testTransferWithWrongCount()
    {
        $formData = [
            // 随机 transfer 或者 vc
            'orderType' => $this->faker->randomElement(['transfer']),
            'isTransport' => false,
            '_id' => 'kXRsdr',
            'commodities' => [
                [
                    // 商品总数量必须是大于等于1的整数
                    'count' => $this->faker->randomElement([null, -1, 0, 1.1]),
                    'id' => $this->commodity->id,
                    'newBarcodes' => [
                        [
                            'new_barcode' => '中文',
                            'count' => 1,
                        ]
                    ]
                ]
            ],
            'boxes' => [],
            'formData' => [
                'consigneeAddress' => [
                    'street1' => '4898 Forest Avenue',
                    'country' => '中国',
                    'city' => 'New York',
                    'postal_code' => '10011'
                ],
                'sub_box_type' => false
            ],
            "warehouseId" => $this->warehouse->id
        ];

        $this->signIn($this->user)->postJson(route('home.outbound-orders.store'), $formData)
            ->assertStatus(400)
            ->assertSee('\u5546\u54c1\u603b\u6570\u91cf\u5fc5\u987b\u662f\u5927\u4e8e\u7b49\u4e8e1\u7684\u6574\u6570');
        // 商品总数量必须是大于等于1的整数
    }

    /**
     * transfer 多条码验证
     */
    public function testTransferOrderWithNewBarcodeFail()
    {
        $formData = [
            // transfer
            'orderType' => $this->faker->randomElement(['transfer']),
            'isTransport' => false,
            '_id' => 'kXRsdr',
            'commodities' => [
                [
                    'count' => 1,
                    'id' => $this->commodity->id,
                    'newBarcodes' => [
                        [
                            'new_barcode' => '中文',
                            'count' => 1,
                        ]
                    ]
                ]
            ],
            'boxes' => [],
            'formData' => [
                'consigneeAddress' => [
                    'street1' => '4898 Forest Avenue',
                    'country' => '中国',
                    'city' => 'New York',
                    'postal_code' => '10011'
                ],
                'sub_box_type' => false
            ],
            "warehouseId" => $this->warehouse->id
        ];

        // 新条码 必须全部由字母、数字、中划线或下划线字符构成
        $this->signIn($this->user)->postJson(route('home.outbound-orders.store'), $formData)
            ->assertStatus(400)
            ->assertSee('\u5fc5\u987b\u5168\u90e8\u7531\u5b57\u6bcd\u3001\u6570\u5b57\u3001\u4e2d\u5212\u7ebf\u6216\u4e0b\u5212\u7ebf\u5b57\u7b26\u6784\u6210');

        // 新条码 最小长度为 5 字符
        $formData['commodities'][0]['newBarcodes'][0]['new_barcode'] = '1234';
        $this->signIn($this->user)->postJson(route('home.outbound-orders.store'), $formData)
            ->assertStatus(400)
            ->assertSee('\u7684\u6700\u5c0f\u957f\u5ea6\u4e3a 5 \u5b57\u7b26');

        // 新条码 数量 不能小于1
        $formData['commodities'][0]['newBarcodes'][0]['new_barcode'] = '12345';
        $formData['commodities'][0]['newBarcodes'][0]['count'] = 2;
        $formData['commodities'][0]['newBarcodes'][1]['new_barcode'] = '67890';
        $formData['commodities'][0]['newBarcodes'][1]['count'] = -1;
        $this->signIn($this->user)->postJson(route('home.outbound-orders.store'), $formData)
            ->assertStatus(400)
            ->assertSee('\u4e0d\u80fd\u5c0f\u4e8e 1');
    }

    /**
     * 出库单创建 - customer_label + 包材选择
     * @test
     * @group feature/bulk
     */
    public function testCreateCustomerLabelBulkOutboundOrdersWithMaterial()
    {
        // 传一个错误的包材，应该会校验出来
        $this->customLabelFormData['package_type'] = 'abc';
        $this->signIn($this->user)
            ->postJson(route('home.outbound-orders.store'), $this->customLabelFormData)
            ->assertStatus(422);

        // 不传递包材，能正常创建
        $this->customLabelFormData['package_type'] = null;
        $this->signIn($this->user)
            ->postJson(route('home.outbound-orders.store'), $this->customLabelFormData)
            ->assertStatus(200);
        $order = OutboundOrder::latest('id')->first();
        $this->assertEquals($order->package_type, null);

        // 传递一个正确的包材，能正常创建
        $this->customLabelFormData['package_type'] = OutboundOrder::PACKAGE_TYPE_BUBBLE;
        $this->customLabelFormData['tracking_no'] = date('YmdHis') . rand(1, 1000);
        $this->signIn($this->user)
            ->postJson(route('home.outbound-orders.store'), $this->customLabelFormData)
            ->assertStatus(200);
        $order = OutboundOrder::latest('id')->first();
        $this->assertEquals($order->package_type, OutboundOrder::PACKAGE_TYPE_BUBBLE);
    }

    /**
     * 出库单创建 - bill_to_third + 包材选择
     * @test
     * @group feature/bulk
     */
    public function testCreateBillToThirdBulkOutboundOrdersWithMaterial()
    {
        $data = [
            'items' => [
                [
                    'id' => $this->commodity->id,
                    'count' => 1,
                ],
            ],
            'label_image_url' => null,
            'tracking_no' => null,
            'ship_from' => [
                'phone' => null,
                'contact_name' => null,
            ],
            'reference_1' => '1843373',
            'reference_2' => '20230407_82793_BILL_TO_THIRD_7',
            'shipping_channel_key' => 'UPS_GRD',
            'billThirdParty' => [
                'bill_third_party_account' => 'R863V3',
                'bill_third_party_postal_code' => '29180',
            ],
            'packing_slip_url' => 'packing_slip_url.pdf',
            'packing_list_url' => 'packing_list-of-xxx.pdf',
            'invoice_url' => 'invoice-of-xxx.pdf',
            'other_url' => 'other-url-xxx.pdf',
            'ship_to' => [
                'contact_name' => 'Verol Simon',
                'phone' => '(214) 668-8076',
                'email' => null,
                'street1' => '3128 Crest Ridge Dr',
                'street2' => null,
                'country' => 'US',
                'state' => 'TX',
                'city' => 'Dallas',
                'postal_code' => '75228',
            ],
            'orderType' => 'bill_to_third',
        ];

        // 发一个错误的包材，应该会校验出来
        $data['package_type'] = 'abc';
        $this->signIn($this->user)
            ->postJson(route('home.outbound-orders.store'), $data)
            ->assertStatus(422);

        // 不传递包材，能正常创建
        $data['package_type'] = null;
        $this->signIn($this->user)
            ->postJson(route('home.outbound-orders.store'), $data)
            ->assertStatus(200);
        $order = OutboundOrder::latest('id')->first();
        $this->assertEquals($order->package_type, null);

        // 不传递包材，能正常创建
        $data['package_type'] = OutboundOrder::PACKAGE_TYPE_BUBBLE;
        $this->signIn($this->user)
            ->postJson(route('home.outbound-orders.store'), $data)
            ->assertStatus(200);
        $order = OutboundOrder::latest('id')->first();
        $this->assertEquals($order->package_type, OutboundOrder::PACKAGE_TYPE_BUBBLE);
        $this->assertNotNull($order->refresh()->packing_slip_url);
        $this->assertNotNull($order->packing_list_url);
        $this->assertNotNull($order->invoice_url);
        $this->assertNotNull($order->other_url);
    }

     /**
     * 大宗出库单创建 - customer_label - 成功
     * @test
     * @group feature/bulk
     */
    public function testCreateCustomerLabelBulkOutboundOrdersSuccess()
    {
        $formData = $this->customLabelFormData;
        $formData['reference_1'] = OutboundOrder::calcRef2($this->user->id, OutboundOrder::TYPE_CUSTOMER_LABEL);
        $commodity = factory(Commodity::class)->create(['user_id' => $this->user->id]);
        $formData['items'] = array_merge($formData['items'], [
            [
                'id' => $commodity->id,
                'count' => 2,
            ],
        ]);
        $testResponse = $this->signIn($this->user)->postJson(route('home.outbound-orders.store'), $formData);
        $testResponse->assertStatus(200);
        // 断言 packing slip url 被正确写入
        $order = OutboundOrder::query()->latest('id')->first();
        $this->assertEquals($order->packing_slip_url, Helper::ossUrl('packing_slip_url.pdf'));
        $this->assertStringContainsString($order->orderId, $order->label_md5);
    }


    /**
     * 大宗出库单创建 - customer_label - tracking_no 重复
     * @test
     * @group feature/bulk
     */
    public function testCreateCustomerLabelBulkOutboundOrdersTrackingNoExist()
    {
        $formData = $this->customLabelFormData;
        $formData['box']['tracking_no'] = '1234567890';

        $this->signIn($this->user)->postJson(route('home.outbound-orders.store'), $formData);
        $response = $this->signIn($this->user)->postJson(route('home.outbound-orders.store'), $formData);

        $response->assertStatus(422);
        $response->assertJsonFragment(
            [
                'message' => 'Order Tracking重复'
            ]
        );
    }

    /**
     * 大宗出库单-确认-成功
     * @test
     * @group feature/bulk
     */
    public function testConfirmBulkOutboundOrdersSuccess()
    {
        $this->commodityWarehouseCreateOrUpdate([
            'commodity_id' => $this->commodity->id,
            'warehouse_id' => $this->warehouse->id,
            'storage_area' => Warehouse::AREA_RACK,
        ]);

        $container = factory(WarehouseStorage::class)->create([
            'warehouse_id' => $this->warehouse->id,
            'type' => WarehouseStorage::TYPE_BOX,
            'user_id' => $this->user->id,
            'storage_area' => Warehouse::AREA_RACK,
            'commodity_id' => $this->commodity->id,
            'maxcount' => 1000,
            'is_transport' => false,
        ]);

        $storageBox = factory(WarehouseStorageBox::class)->create([
            'container_id' => $container,
        ]);

        $item = factory(WarehouseStorageBoxCommodity::class)->create([
            'commodity_id' => $this->commodity->id,
            'box_id' => $storageBox->id,
            'mounted_count' => 100,
            'count' => 100,
            'storage_area' => Warehouse::AREA_RACK,
            'container_id' => $container->container_id,
            'warehouse_id' => $this->warehouse->id,
        ]);
        $container->take_batch_time = $item->put_on_at;
        $container->take_batch_id = $item->id;
        $container->save();

        $commodityWarehouse = $this->commodity->commodityWarehouse(1);
        $commodityWarehouse->total_mounted_count = 100;
        $commodityWarehouse->save();

        $formData = [
            'orderType' => 'transfer',
            'isTransport' => false,
            'commodities' => [
                [
                    'count' => 1,
                    'id' => $this->commodity->id
                ]
            ],
            'boxes' => [],
            'formData' => [
                'consigneeAddress' => [
                    'company_name' => '123213',
                    'street1' => '123123',
                    'street2' => '123123',
                    'state' => '123123',
                    'city' => '123123',
                    'postal_code' => '1231'
                ],
                'sub_box_type' => false,
                'warehouse_code' => '123123',
                'third_part_order_id' => $this->faker->numberBetween(1, 10000),
                'reference_1' => $this->faker->word()
            ],
            "warehouseId" => $this->warehouse->id
        ];
        $storeResponse = $this->signIn($this->user)->postJson(route('home.outbound-orders.store'), $formData);
        $storeResponse->assertOk();

        $order = OutboundOrder::query()->orderBy('id', 'desc')->first();

        $testResponse = $this->signIn($this->user)->patchJson(
            route('home.outbound-orders.change-state', ['id' => $order->id]),
            [
                'event' => 'confirm'
            ]
        );
        $testResponse->assertStatus(200);
    }


    /**
     * 大宗出库单更新 - customer_label - 成功
     * @test
     * @group feature/bulk
     */
    public function testCustomerLabelBulkOutboundOrdersUpdateSuccess()
    {
        $this->withoutExceptionHandling();
        $order = factory(OutboundOrder::class)->create([
            'order_type' => OutboundOrder::TYPE_CUSTOMER_LABEL,
            'user_id' => $this->user->id,
            'shipping_channel_key' => 'UPS_GRD',
        ]);
        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id,
            'orderable_type' => OutboundOrder::class,
        ]);

        $this->signIn($this->user)->patchJson(
            route('home.outbound-orders.update', ['outbound_order' => $order->id]),
            [
                'items' => [
                    [
                        'id' => $this->commodity->id,
                        'count' => $this->faker->numberBetween(1, 100)
                    ]
                ],
                'label_image_url' => 'https://cdn-assets.iannil.net/label-of-pdfs/2023/11/label-of-pdfs-7295-B800002311150002.pdf',
                'tracking_no' => $this->faker->word(),
                'packing_slip_url' => 'packing_slip_url.pdf',
                'reference_1' => $this->faker->word(),
                'warehouseId' => $this->warehouse->id,
                'refNo' => $this->faker->word()
            ]
        )->assertStatus(200);
        $this->assertEquals($order->refresh()->packing_slip_url, Helper::ossUrl('packing_slip_url.pdf'));
    }
/**
     * 大宗出库单创建 - transfer + 转运（is_transport=true）- 成功
     * @test
     * @group feature/bulk
     */
    public function testCreateTransferOrdersWithTransportSuccess()
    {
        $this->commodityWarehouseCreateOrUpdate([
            'commodity_id' => $this->commodity->id,
            'warehouse_id' => $this->warehouse->id,
            'storage_area' => Warehouse::AREA_RACK,
        ]);

        // 创建一个头程（入库单）
        $inboundOrder = factory(InboundOrder::class)->create([
            'user_id' => $this->user->id,
            'warehouse_id' => $this->warehouse->id,
            'is_transport' => true, // 标记为转运头程
            'entry_type' => InboundOrder::TYPE_EXPRESS, // 快递类型
        ]);

        $inboundBoxes = [];
        $boxesData = [];
        $boxAndItemCount = 3;

        for ($i = 0; $i < $boxAndItemCount; $i++) {
            // 创建头程的箱子
            $inboundBox = factory(InboundOrderBox::class)->create([
                'entry_id' => $inboundOrder->id,
                'state' => InboundOrderBox::STATE_CHECKED, // 标记为已上架
            ]);
            $inboundBox->state = InboundOrderBox::STATE_CHECKED;
            $inboundBox->save();

            // 在箱子中添加商品
            factory(InboundOrderBoxItem::class)->create([
                'box_id' => $inboundBox->id,
                'commodity_id' => factory(Commodity::class)->create([
                    'user_id' => $this->user->id,
                ])->id,
                'count' => 1, // 每个箱子放1个商品
                'mounted_count' => 1, // 可用数量
            ]);

            $inboundBoxes[] = $inboundBox;

            // 添加到提交数据中
            $boxesData[] = [
                'box_id' => $inboundBox->id,
                'items' => [
                    [
                        'commodity_id' => $this->commodity->id,
                        'count' => 1
                    ]
                ]
            ];
        }

        $container = factory(WarehouseStorage::class)->create([
            'warehouse_id' => $this->warehouse->id,
            'type' => WarehouseStorage::TYPE_BOX,
            'user_id' => $this->user->id,
            'storage_area' => Warehouse::AREA_RACK,
            'commodity_id' => $this->commodity->id,
            'maxcount' => 1000,
            'is_transport' => true,
        ]);

        $storageBox = factory(WarehouseStorageBox::class)->create([
            'container_id' => $container,
        ]);

        $item = factory(WarehouseStorageBoxCommodity::class)->create([
            'commodity_id' => $this->commodity->id,
            'box_id' => $storageBox->id,
            'mounted_count' => 100,
            'count' => 100,
            'storage_area' => Warehouse::AREA_RACK,
            'container_id' => $container->container_id,
            'warehouse_id' => $this->warehouse->id,
        ]);
        $container->take_batch_time = $item->put_on_at;
        $container->take_batch_id = $item->id;
        $container->save();

        $commodityWarehouse = $this->commodity->commodityWarehouse(1);
        $commodityWarehouse->total_mounted_count = 100;
        $commodityWarehouse->save();

        // 确保InboundOrderBox存在并可以通过ID找到
        $boxFromDB = InboundOrderBox::find($inboundBoxes[0]->id);
        $this->assertNotNull($boxFromDB, "无法通过ID找到入库箱子");

        $formData = [
            'orderType' => 'transfer',
            'isTransport' => true, // 设置为转运
            'boxes' => $boxesData, // 提交100个箱子
            'formData' => [
                'consigneeAddress' => [
                    'company_name' => '测试公司',
                    'street1' => '测试地址1',
                    'street2' => '测试地址2',
                    'state' => '测试州',
                    'city' => '测试城市',
                    'postal_code' => '123456',
                    'country' => '中国'
                ],
                'sub_box_type' => false,
                'warehouse_code' => '测试仓库代码',
                'third_part_order_id' => $this->faker->numberBetween(1, 10000),
                'reference_1' => $this->faker->word(),
                'shipping_channel_key' => 'UPS_GRD'  // 添加物流渠道
            ],
            'entryId' => $inboundOrder->id, // 设置转运头程ID
            "warehouseId" => $this->warehouse->id
        ];

        // 发送请求并验证响应
        $response = $this->signIn($this->user)->postJson(route('home.outbound-orders.store'), $formData);
        $response->assertOk();

        // 验证订单是否成功创建并且是转运类型
        $order = OutboundOrder::query()->orderBy('id', 'desc')->first();
        $this->assertNotNull($order);
        $this->assertEquals('transfer', $order->order_type);
        $this->assertEquals(true, $order->is_transport);

        $this->assertEquals($boxAndItemCount, $order->items()->count());
        $this->assertEquals(1, $order->items()->first()->count);

        // 验证收货地址是否正确
        $this->assertNotNull($order->shipTo);
        $this->assertEquals('测试公司', $order->shipTo->company_name);
        $this->assertEquals('测试地址1', $order->shipTo->street1);
        $this->assertEquals('测试城市', $order->shipTo->city);
        $this->assertEquals('中国', $order->shipTo->country);
        $this->assertEquals($boxAndItemCount, $order->boxes()->count(), "应该创建{$boxAndItemCount}个出库箱子");
    }

    public function tearDown(): void
    {
        parent::tearDown();
    }
}

// @codingStandardsIgnoreEnd
