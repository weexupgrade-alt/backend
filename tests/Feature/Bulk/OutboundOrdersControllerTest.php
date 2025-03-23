<?php

namespace Tests\Feature\Bulk;

use App\BulkOutboundOrder;
use App\Commodity;
use App\Helper;
use App\OrderAddress;
use App\OrderItem;
use App\OutboundOrder;
use App\OutboundOrderDeliveryBox;
use App\OutboundOrderDeliveryBoxItem;
use App\PackingMaterial;
use App\User;
use App\Warehouse;
use App\WarehouseStorage;
use App\WarehouseStorageBox;
use App\WarehouseStorageBoxCommodity;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\FeatureTestCase;
use Tests\Traits\SignIn;
use App\InboundOrder;
use App\InboundOrderBox;
use App\InboundOrderBoxItem;

class OutboundOrdersControllerTest extends FeatureTestCase
{
    use SignIn;
    use WithFaker;

    private $user = null;
    private $warehouse = null;
    private $bulkCommodity = null;
    private $customLabelFormData = null;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);

        $user = User::query()->first();
        $user->balance = 100;
        $user->credit = 100;
        $user->save();
        $this->mockUserPanel($user->getAttributes());
        $this->user = $user;

        $this->warehouse = factory(Warehouse::class)->create();
        $packingMaterialSmall = new PackingMaterial([
            'name' => '小箱子',
            'charge' => 5,
            'length' => 8,
            'width' => 6,
            'height' => 5,
            'weight' => 20,
        ]);
        $packingMaterialSmall->save();

        $packingMaterialMiddle = new PackingMaterial([
            'name' => '中等箱子',
            'charge' => 7,
            'length' => 9,
            'width' => 8,
            'height' => 6,
            'weight' => 25,
        ]);
        $packingMaterialMiddle->save();


        $this->bulkCommodity = factory(Commodity::class)->create([
            'user_id' => $user->id,
            'width' => $this->faker->numberBetween(1, 10),
            'height' => $this->faker->numberBetween(1, 10),
            'length' => $this->faker->numberBetween(1, 10),
            'weight' => $this->faker->numberBetween(1, 10),
        ]);

        $this->customLabelFormData = [
            'box' => [
                '_id' => 'gbFKtv',
                'items' => [
                    [
                        'id' => $this->bulkCommodity->id,
                        'count' => $this->faker->numberBetween(1, 100)
                    ]
                ],
                'label_image_url' => 'https://cdn-assets.iannil.net/label-of-pdfs/2023/11/label-of-pdfs-7295-B800002311150002.pdf',
                'tracking_no' => $this->faker->word()
            ],
            'reference_1' => $this->faker->word(),
            'orderType' => 'customer_label',
            'warehouseId' => $this->warehouse->id,
            'refNo' => $this->faker->word(),
            'packing_slip_url' => 'packing_slip_url'
        ];
    }

    /**
     * 大宗出库单创建 - customer_label - 成功
     * @test
     * @group feature/bulk
     */
    public function testCreateCustomerLabelBulkOutboundOrdersSuccess()
    {
        $testResponse = $this->signIn($this->user)->postJson(route('home.outbound-orders.store'), $this->customLabelFormData);
        $testResponse->assertStatus(200);
        // 断言 packing slip url 被正确写入
        $order = BulkOutboundOrder::query()->latest('id')->first();
        $this->assertEquals($order->packing_slip_url, Helper::ossUrl('packing_slip_url'));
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
                'message' => 'Box1 Tracking重复'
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
            'commodity_id' => $this->bulkCommodity->id,
            'warehouse_id' => $this->warehouse->id,
            'storage_area' => Warehouse::AREA_RACK,
        ]);

        $container = factory(WarehouseStorage::class)->create([
            'warehouse_id' => $this->warehouse->id,
            'type' => WarehouseStorage::TYPE_BOX,
            'user_id' => $this->user->id,
            'storage_area' => Warehouse::AREA_RACK,
            'commodity_id' => $this->bulkCommodity->id,
            'maxcount' => 1000,
            'is_transport' => false,
        ]);

        $storageBox = factory(WarehouseStorageBox::class)->create([
            'container_id' => $container,
        ]);

        $item = factory(WarehouseStorageBoxCommodity::class)->create([
            'commodity_id' => $this->bulkCommodity->id,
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

        $commodityWarehouse = $this->bulkCommodity->commodityWarehouse(1);
        $commodityWarehouse->total_mounted_count = 100;
        $commodityWarehouse->save();

        $formData = [
            'orderType' => 'transfer',
            'isTransport' => false,
            'commodities' => [
                [
                    'count' => 1,
                    'id' => $this->bulkCommodity->id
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

        $order = BulkOutboundOrder::query()->orderBy('id', 'desc')->first();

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
        $order = factory(BulkOutboundOrder::class)->create([
            'order_type' => BulkOutboundOrder::TYPE_CUSTOMER_LABEL,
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
                'box' => [
                    '_id' => 'gbFKtv',
                    'items' => [
                        [
                            'id' => $this->bulkCommodity->id,
                            'count' => $this->faker->numberBetween(1, 100)
                        ]
                    ],
                    'label_image_url' => 'https://cdn-assets.iannil.net/label-of-pdfs/2023/11/label-of-pdfs-7295-B800002311150002.pdf',
                    'tracking_no' => $this->faker->word(),
                ],
                'packing_slip_url' => 'packing_slip_url',
                'reference_1' => $this->faker->word(),
                'warehouseId' => $this->warehouse->id,
                'refNo' => $this->faker->word()
            ]
        )->assertStatus(200);
        $this->assertEquals($order->refresh()->packing_slip_url, Helper::ossUrl('packing_slip_url'));
    }

    /**
     * 大宗出库查看列表 - barCode sku orderId tracking_no 筛选 - 成功
     * @group feature/bulk/OutboundOrders
     */
    public function testBulkOutboundOrdersListBarcodeSkuFilterSuccess()
    {
        $res = $this->signIn($this->user)->get(
            route(
                'home.outbound-orders.index',
                [
                    'multiSkuOrBarCode' => 'tetfsdfs,3243243',
                    'multiOrderIdOrTrackingNo' => 'abcd,efg',
                ]
            )
        )->assertStatus(200);
    }


    /**
     * 大宗出库单创建 - customer_label + 包材选择
     * @test
     * @group feature/bulk
     */
    public function testCreateCustomerLabelBulkOutboundOrdersWithMaterial()
    {
        // 传一个错误的包材，应该会校验出来
        $this->customLabelFormData['box']['package_type'] = 'abc';
        $this->signIn($this->user)
            ->postJson(route('home.outbound-orders.store'), $this->customLabelFormData)
            ->assertStatus(422);

        // 不传递包材，能正常创建
        $this->customLabelFormData['box']['package_type'] = null;
        $this->signIn($this->user)
            ->postJson(route('home.outbound-orders.store'), $this->customLabelFormData)
            ->assertStatus(200);
        $order = BulkOutboundOrder::latest('id')->first();
        $this->assertEquals($order->boxes()->first()->package_type, null);

        // 传递一个正确的包材，能正常创建
        $this->customLabelFormData['box']['package_type'] = OutboundOrder::PACKAGE_TYPE_BUBBLE;
        $this->customLabelFormData['box']['tracking_no'] = date('YmdHis') . rand(1, 1000);
        $this->signIn($this->user)
            ->postJson(route('home.outbound-orders.store'), $this->customLabelFormData)
            ->assertStatus(200);
        $order = BulkOutboundOrder::latest('id')->first();
        $this->assertEquals($order->boxes()->first()->package_type, OutboundOrder::PACKAGE_TYPE_BUBBLE);
    }

    /**
     * 大宗出库单创建 - bill_to_third + 包材选择
     * @test
     * @group feature/bulk
     */
    public function testCreateBillToThirdBulkOutboundOrdersWithMaterial()
    {
        $data = [
            'box' => [
                '_id' => '484911874228490240',
                'items' => [
                    [
                        'id' => $this->bulkCommodity->id,
                        'count' => 1,
                    ],
                ],
                'label_image_url' => null,
                'tracking_no' => null,
            ],
            'formData' => [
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
                'packing_slip_url' => 'packing_slip_url',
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
            ],
            'billThirdParty' => [
                'bill_third_party_account' => 'R863V3',
                'bill_third_party_postal_code' => '29180',
            ],
            'orderType' => 'bill_to_third',
        ];

        // 发一个错误的包材，应该会校验出来
        $data['box']['package_type'] = 'abc';
        $this->signIn($this->user)
            ->postJson(route('home.outbound-orders.store'), $data)
            ->assertStatus(422);

        // 不传递包材，能正常创建
        $data['box']['package_type'] = null;
        $this->signIn($this->user)
            ->postJson(route('home.outbound-orders.store'), $data)
            ->assertStatus(200);
        $order = BulkOutboundOrder::latest('id')->first();
        $this->assertEquals($order->boxes()->first()->package_type, null);

        // 不传递包材，能正常创建
        $data['box']['package_type'] = OutboundOrder::PACKAGE_TYPE_BUBBLE;
        $this->signIn($this->user)
            ->postJson(route('home.outbound-orders.store'), $data)
            ->assertStatus(200);
        $order = BulkOutboundOrder::latest('id')->first();
        $this->assertEquals($order->boxes()->first()->package_type, OutboundOrder::PACKAGE_TYPE_BUBBLE);
        $this->assertEquals($order->refresh()->packing_slip_url, Helper::ossUrl('packing_slip_url'));
    }

    /**
     * 大宗 vc/transfer 订单创建/更新支持多条码*数量
     */
    public function testTransferAndVCBulkOutboundOrderWithNewBarcode()
    {
        $formData = [
            // transfer
            'orderType' => $this->faker->randomElement(['transfer']),
            'isTransport' => false,
            'commodities' => [
                [
                    'count' => 2,
                    'id' => $this->bulkCommodity->id,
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
        $this->assertStringContainsString('新条码数量与商品数量不一致', $message);

        // 数量一致，应当能创建成功，且应当写入到了新的表里面
        $formData['commodities'][0]['newBarcodes'][1]['count'] = 1;
        $this->signIn($this->user)->postJson(route('home.outbound-orders.store'), $formData)->assertStatus(200);
        $order = BulkOutboundOrder::latest('id')->first();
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

        $order->state = BulkOutboundOrder::STATE_WAITING_FOR_SHIP;
        $order->save();
    }


    /**
     * 大宗 vc/transfer 总数量验证
     */
    public function testBulkOutboundOrderWitWrongCount()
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
                    'id' => $this->bulkCommodity->id,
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
     * 大宗 vc/transfer 多条码验证
     */
    public function testBulkOutboundOrderWithNewBarcodeFail()
    {
        $formData = [
            // transfer
            'orderType' => $this->faker->randomElement(['transfer']),
            'isTransport' => false,
            '_id' => 'kXRsdr',
            'commodities' => [
                [
                    'count' => 1,
                    'id' => $this->bulkCommodity->id,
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
     * 查看详情
     */
    public function testShow()
    {
        $order = factory(BulkOutboundOrder::class)->create([
            'user_id' => $this->user->id,
            'warehouse_id' => 1,
            'type' => BulkOutboundOrder::TYPE_TRANSFER,
            'shipping_channel_key' => 'UPS_GRD',
        ]);

        $material = factory(PackingMaterial::class)->create();
        $box = factory(OutboundOrderDeliveryBox::class)->create([
            'order_id' => $order->id,
            'packing_material_id' => $material->id,
        ]);

        $bulkCommodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        factory(OutboundOrderDeliveryBoxItem::class)->create([
            'box_id' => $box->id,
            'commodity_id' => $bulkCommodity->id,
            'count' => 1,
        ]);
        $order->items()->save(new OrderItem([
            'commodity_id' => $bulkCommodity->id,
            'count' => 1,
        ]));
        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id,
            'orderable_type' => OutboundOrder::class,
        ]);

        $response = $this->signIn($this->user)->getJson(route('home.outbound-orders.show', ['outbound_order' => $order->id]));
        $order = $response->json('data.order');
        $this->assertArrayHasKey('items', $order);
        $this->assertArrayHasKey('commodity', $order['items'][0]);
        $this->assertArrayHasKey('ship_to', $order);
    }

    /**
     * 大宗出库单-确认
     * @test
     * @group feature/bulk
     */
    public function testConfirmBulkOutboundOrdersBillToThird()
    {
        $this->commodityWarehouseCreateOrUpdate([
            'commodity_id' => $this->bulkCommodity->id,
            'warehouse_id' => $this->warehouse->id,
            'storage_area' => Warehouse::AREA_RACK,
        ]);

        $container = factory(WarehouseStorage::class)->create([
            'warehouse_id' => $this->warehouse->id,
            'type' => WarehouseStorage::TYPE_BOX,
            'user_id' => $this->user->id,
            'storage_area' => Warehouse::AREA_RACK,
            'commodity_id' => $this->bulkCommodity->id,
            'maxcount' => 1000,
            'is_transport' => false,
        ]);

        $storageBox = factory(WarehouseStorageBox::class)->create([
            'container_id' => $container,
        ]);

        $item = factory(WarehouseStorageBoxCommodity::class)->create([
            'commodity_id' => $this->bulkCommodity->id,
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

        $commodityWarehouse = $this->bulkCommodity->commodityWarehouse(1);
        $commodityWarehouse->total_mounted_count = 100;
        $commodityWarehouse->save();

        $formData = [
            'box' => [
                '_id' => '484911874228490240',
                'items' => [
                    [
                        'id' => $this->bulkCommodity->id,
                        'count' => 1,
                    ],
                ],
                'label_image_url' => null,
                'tracking_no' => null,
            ],
            'formData' => [
                'ship_from' => [
                    'phone' => null,
                    'contact_name' => null,
                ],
                'reference_1' => '1843373',
                'reference_2' => '20230407_82793_BILL_TO_THIRD_7',
                'shipping_channel_key' => 'FedEx_GRD',
                'billThirdParty' => [
                    'bill_third_party_account' => 'R863V3',
                    'bill_third_party_postal_code' => '29180',
                ],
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
            ],
            'billThirdParty' => [
                'bill_third_party_account' => 'R863V3',
                'bill_third_party_postal_code' => '29180',
            ],
            'orderType' => 'bill_to_third',
        ];
        $this->signIn($this->user)->postJson(route('home.outbound-orders.store'), $formData);

        $order = BulkOutboundOrder::query()->orderBy('id', 'desc')->first();

        $testResponse = $this->signIn($this->user)->patchJson(
            route('home.outbound-orders.change-state', ['id' => $order->id]),
            [
                'event' => 'confirm'
            ]
        );
        $testResponse->assertStatus(400);

        $formData['deliveries'][0]['formData']['shipping_channel_key'] = 'FedEx_GRD';
        $this->signIn($this->user)->postJson(route('home.outbound-orders.store'), $formData);

        $order = BulkOutboundOrder::query()->orderBy('id', 'desc')->first();

        $testResponse = $this->signIn($this->user)->patchJson(
            route('home.outbound-orders.change-state', ['id' => $order->id]),
            [
                'event' => 'confirm'
            ]
        );
        $testResponse->assertStatus(400);

        $formData['deliveries'][0]['formData']['shipping_channel_key'] = 'FedEx_GRD_LARGE';
        $this->signIn($this->user)->postJson(route('home.outbound-orders.store'), $formData);

        $order = BulkOutboundOrder::query()->orderBy('id', 'desc')->first();

        $order->bill_third_party_account = null;
        $order->bill_third_party_postal_code = null;
        $order->save();
        $testResponse = $this->signIn($this->user)->patchJson(
            route('home.outbound-orders.change-state', ['id' => $order->id]),
            [
                'event' => 'confirm'
            ]
        );
        $testResponse->assertStatus(400);
    }

    /**
     * 大宗出库单创建 - transfer + 转运（is_transport=true）- 成功
     * @test
     * @group feature/bulk
     */
    public function testCreateTransferBulkOutboundOrdersWithTransportSuccess()
    {
        $this->commodityWarehouseCreateOrUpdate([
            'commodity_id' => $this->bulkCommodity->id,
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
                        'commodity_id' => $this->bulkCommodity->id,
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
            'commodity_id' => $this->bulkCommodity->id,
            'maxcount' => 1000,
            'is_transport' => true,
        ]);

        $storageBox = factory(WarehouseStorageBox::class)->create([
            'container_id' => $container,
        ]);

        $item = factory(WarehouseStorageBoxCommodity::class)->create([
            'commodity_id' => $this->bulkCommodity->id,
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

        $commodityWarehouse = $this->bulkCommodity->commodityWarehouse(1);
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
        $order = BulkOutboundOrder::query()->orderBy('id', 'desc')->first();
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
}
