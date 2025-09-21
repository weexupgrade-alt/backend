<?php

namespace Tests\Api\V3;

use App\BulkOutboundOrder;
use App\Commodity;
use App\Helper;
use App\Http\Requests\Api\V3\OutboundOrderTransferRequest;
use App\InboundOrder;
use App\InboundOrderBox;
use App\InboundOrderBoxItem;
use App\OrderAddress;
use App\OrderItem;
use App\OutboundOrder;
use App\OutboundOrderDeliveryBox;
use App\OutboundOrderDeliveryBoxItem;
use App\User;
use Database\Seeders\TestingSeeder;
use Database\Seeders\UsersERPNamesSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\Validator;
use Tests\FeatureTestCase;

// @codingStandardsIgnoreStart
class OutboundOrdersV3TransferControllerTest extends FeatureTestCase
{
    use \phpmock\phpunit\PHPMock;
    use WithFaker;
    use DatabaseTransactions;
    
    protected string $testPDFBase64;
    protected string $testJPGBase64;
   public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);

        $this->user = User::find(80000);
        $this->user->api_token = str_random(10);
        $this->user->erp_names = UsersERPNamesSeeder::userERPList('testing')['80000'];
        $this->user->save();
        $this->testPDFBase64 = base64_encode(file_get_contents(base_path('tests/files/test.pdf')));
        $this->testJPGBase64 = base64_encode(file_get_contents(base_path('tests/files/test.png')));

        // 对这个方法 注入 Helper.php -> uploadOss() 默认返回 https://pdf/test.pdf
        $this->mock(Helper::class, function ($mock) {
            $mock->shouldReceive('uploadOss')
                ->andReturn('https://pdf/test.pdf');
        });
    }

    /**
     * 创建一个 Validator 实例，使用 OutboundOrderTransferRequest 的规则和消息
     *
     * @param array $data 请求数据
     * @return \Illuminate\Contracts\Validation\Validator
     */
    protected function getValidator(array $data)
    {
        $request = new OutboundOrderTransferRequest();

        // 预填充请求数据，方便验证
        $request->merge($data);

        // 返回 Validator 实例
        return Validator::make($data, $request->rules(), $request->messages());
    }

    /**
     * 测试 isTransport 字段必填验证
     */
    public function testIsTransportRequired()
    {
        $validator = $this->getValidator([]); // 空数据，必定失败
        $this->assertTrue($validator->fails(), '验证应失败，因为 isTransport 缺失');
        $this->assertArrayHasKey('isTransport', $validator->errors()->messages(), '应包含 isTransport 错误');
    }

    /**
     * 测试 isTransport 字段必须是布尔值
     */
    public function testIsTransportBoolean()
    {
        $validator = $this->getValidator(['isTransport' => 'not_boolean']); // 非布尔值
        $this->assertTrue($validator->fails(), '验证应失败，因为 isTransport 不是布尔值');
        $this->assertArrayHasKey('isTransport', $validator->errors()->messages());
    }

    /**
     * 测试当 isTransport=false 时 commodityItems 必填验证
     */
    public function testCommodityItemsRequiredIfIsTransportFalse()
    {
        $validator = $this->getValidator([
            'isTransport' => false,
        ]);
        $this->assertTrue($validator->fails(), 'commodityItems 缺失时验证应失败');
        $this->assertArrayHasKey('commodityItems', $validator->errors()->messages());
    }

    /**
     * 测试 commodityId 字段必填和格式验证
     */
    public function testCommodityIdRequiredAndRegex()
    {
        // 测试 commodityId 为空字符串
        $data = [
            'isTransport' => false,
            'commodityItems' => [
                [
                    'commodityId' => '', // 为空，必填失败
                    'count' => 1,
                    'newBarcodes' => [
                        ['newBarcode' => 'ABC123', 'count' => 1]
                    ],
                ],
            ],
        ];

        $validator = $this->getValidator($data);
        $this->assertTrue($validator->fails(), 'commodityId 为空，应失败');
        $this->assertArrayHasKey('commodityItems.0.commodityId', $validator->errors()->messages());

        // 测试 commodityId 格式错误（包含非数字字符）
        $data['commodityItems'][0]['commodityId'] = 'abc123';
        $validator = $this->getValidator($data);
        $this->assertTrue($validator->fails(), 'commodityId 格式错误，应失败');
        $this->assertArrayHasKey('commodityItems.0.commodityId', $validator->errors()->messages());
    }

    /**
     * 测试 commodityItems.*.count 字段必填、整数及最小值验证
     */
    public function testCommodityCountRequiredIntegerMin()
    {
        $data = [
            'isTransport' => false,
            'commodityItems' => [
                [
                    'commodityId' => '123',
                    'count' => 0, // 小于最小值1
                    'newBarcodes' => [
                        ['newBarcode' => 'ABC123', 'count' => 1]
                    ],
                ],
            ],
        ];

        $validator = $this->getValidator($data);
        $this->assertTrue($validator->fails(), 'count 小于1，应失败');
        $this->assertArrayHasKey('commodityItems.0.count', $validator->errors()->messages());

        // 测试 count 非整数
        $data['commodityItems'][0]['count'] = 'abc';
        $validator = $this->getValidator($data);
        $this->assertTrue($validator->fails(), 'count 非整数，应失败');
        $this->assertArrayHasKey('commodityItems.0.count', $validator->errors()->messages());
    }

    /**
     * 测试 newBarcodes 字段必填及数组类型验证
     */
    public function testNewBarcodesRequiredArray()
    {
        $data = [
            'isTransport' => false,
            'commodityItems' => [
                [
                    'commodityId' => '123',
                    'count' => 1,
                    'newBarcodes' => 'not_array', // 不是数组
                ],
            ],
        ];

        $validator = $this->getValidator($data);
        $this->assertTrue($validator->fails(), 'newBarcodes 非数组，应失败');
        $this->assertArrayHasKey('commodityItems.0.newBarcodes', $validator->errors()->messages());
    }

    /**
     * 测试 newBarcodes 子项字段 newBarcode 和 count 的详细规则
     * @group 213123
     */
    public function testNewBarcodeFieldsValidation()
    {
        $data = [
            'isTransport' => false,
            'commodityItems' => [
                [
                    'commodityId' => '123',
                    'count' => 1,
                    'newBarcodes' => [
                        ['newBarcode' => '', 'count' => 0],           // newBarcode 为空，count 不满足最小值
                        ['newBarcode' => 'inv@lid!', 'count' => 'a'], // newBarcode 格式错误，count 非整数
                    ],
                ],
            ],
        ];

        $validator = $this->getValidator($data);
        $this->assertTrue($validator->fails(), 'newBarcode 和 count 格式均错误，应失败');

        $errors = $validator->errors()->messages();
        $this->assertArrayHasKey('commodityItems.0.newBarcodes.0.count', $errors);
        $this->assertArrayHasKey('commodityItems.0.newBarcodes.1.newBarcode', $errors);
        $this->assertArrayHasKey('commodityItems.0.newBarcodes.1.count', $errors);
    }

    /**
     * 测试当 isTransport=true 时 boxItems 必填规则
     */
    public function testBoxItemsRequiredIfIsTransportTrue()
    {
        $validator = $this->getValidator([
            'isTransport' => true,
        ]);
        $this->assertTrue($validator->fails(), '转运场景缺少 boxItems，应失败');
        $this->assertArrayHasKey('boxItems', $validator->errors()->messages());
    }

    /**
     * 测试 boxItems 字段中 boxId 和 entryId 的规则
     */
    public function testBoxItemsFieldsValidation()
    {
        $data = [
            'isTransport' => true,
            'boxItems' => [
                [
                    'boxId' => '',      // 必填项为空
                    'entryId' => 'abc', // 格式错误
                ],
            ],
        ];

        $validator = $this->getValidator($data);
        $this->assertTrue($validator->fails());

        $errors = $validator->errors()->messages();
        $this->assertArrayHasKey('boxItems.0.boxId', $errors);
    }

    /**
     * 测试 formData 字段必填、类型及具体字段规则
     */
    public function testFormDataRequiredAndFields()
    {
        // 空请求，formData 必填
        $validator = $this->getValidator([]);
        $this->assertTrue($validator->fails(), 'formData 缺失，应失败');
        $this->assertArrayHasKey('formData', $validator->errors()->messages());

        // 部分字段类型错误示例
        $data = [
            'formData' => [
                'country' => '',          // 必填空字符串
                'subBoxType' => 'not_bool',  // 非布尔值
                'reference' => 123,          // 非字符串
            ],
            'isTransport' => false,
            'commodityItems' => [
                [
                    'commodityId' => '123',
                    'count' => 1,
                    'newBarcodes' => [
                        ['newBarcode' => 'ABCDE', 'count' => 1],
                    ],
                ],
            ],
        ];

        $validator = $this->getValidator($data);
        $this->assertTrue($validator->fails(), 'formData 字段类型错误，应失败');

        $errors = $validator->errors()->messages();
        $this->assertArrayHasKey('formData.country', $errors);
        $this->assertArrayHasKey('formData.subBoxType', $errors);
        $this->assertArrayHasKey('formData.reference', $errors);
    }

    /**
     * test 非转运 批量中转
     */
    public function testNonTransferBatchTransfer()
    {
        // 创建一个产品
        $commodity = factory(Commodity::class)->create(
            [
                'user_id' => 80000,
                'weight' => 1,
                'length' => 1,
                'width' => 1,
                'height' => 1
            ]
        );
        $data = [
            "erpName" => "Other",
            'erpOrderId' => 'O' . $this->faker->randomNumber(8),
            "isTransport" => false,
            "warehouseId" => 1,
            "commodityItems" => [
                [
                    "commodityId" => $commodity->id,
                    "count" => 1,
                    "newBarcodes" => [
                        [
                            "newBarcode" => "string",
                            "count" => 1
                        ]
                    ]
                ]
            ],
            "formData" => [
                "warehouseName" => "Amazon",
                "warehouseCode" => "MEM1",
                "thirdPartOrderId" => "ddh",
                "street1" => "3292 E Holmes Rd",
                "street2" => "test2",
                "country" => "US",
                "state" => "TN",
                "city" => "Memphis",
                "postalCode" => "38118",
                "subBoxType" => true,
                "reference" => "test2"
            ],
            "packingListFileBase64" => $this->testPDFBase64,
            "invoiceFileBase64" => $this->testPDFBase64,
            "otherFileBase64" => $this->testPDFBase64
        ];
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('POST', 'api/v3/outbound-orders/transfer', $data);
        $response->assertStatus(200);
        // 断言 packing slip url 被正确写入
        $order = OutboundOrder::query()->latest('id')->first();
        // 检查字段
        $this->assertNotEmpty($order->packing_list_url, $data['packingListFileBase64']);
        $this->assertNotEmpty($order->invoice_url, $data['invoiceFileBase64']);
        $this->assertNotEmpty($order->other_url, $data['otherFileBase64']);
        $this->assertEquals($order->erp_name, $data['erpName']);
        $this->assertEquals($order->erp_order_id, $data['erpOrderId']);
        $this->assertEquals($order->is_transport, $data['isTransport']);
        $this->assertEquals($order->warehouse_id, $data['warehouseId']);
        $this->assertEquals($order->reference_1, $data['formData']['reference']);
        $this->assertEquals($order->sub_box_type, $data['formData']['subBoxType']);

        // 填写一个不存在的产品 ID
        $data['commodityItems'][0]['commodityId'] = "999999"; // 假设这个 ID 不存在
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('POST', 'api/v3/outbound-orders/transfer', $data);
        $response->assertStatus(422);
        $this->assertEquals('产品 ID 999999 不存在', $response->json()['message']);
    }

    /**
     * test 转运 批量中转
     * @group test101
     */
    public function testTransfer()
    {
        // 创建一个产品
        $commodity = factory(Commodity::class)->create(
            [
                'user_id' => 80000,
                'weight' => 1,
                'length' => 1,
                'width' => 1,
                'height' => 1
            ]
        );
        // 创建一个入库订单
        $order = factory(InboundOrder::class)->create(
            [
                'user_id' => 80000,
                'warehouse_id' => 1,
                'is_transport' => true
            ]
        );
        $order->state = InboundOrder::STATE_ON_SHELVES;
        $order->save();
        $entryBox = factory(InboundOrderBox::class)->create([
            'entry_id' => $order->id,
            'order_id' => null
        ]);
        $entryBox->state = InboundOrderBox::STATE_CHECKED;
        $entryBox->save();
        factory(InboundOrderBoxItem::class)->create([
            'commodity_id' => $commodity->id,
            'box_id' => $entryBox->id,
            'count' => 1,
            'mounted_count' => 1,
            'real_count' => 1,
        ]);
        $entryBox2 = factory(InboundOrderBox::class)->create([
            'entry_id' => $order->id,
            'order_id' => null
        ]);
        $entryBox2->state = InboundOrderBox::STATE_CHECKED;
        $entryBox2->save();
        factory(InboundOrderBoxItem::class)->create([
            'commodity_id' => $commodity->id,
            'box_id' => $entryBox2->id,
            'count' => 1,
            'mounted_count' => 1,
            'real_count' => 1,
        ]);

        $order2 = factory(InboundOrder::class)->create(
            [
                'user_id' => 80000,
                'warehouse_id' => 1,
                'is_transport' => true
            ]
        );
        $order2->state = InboundOrder::STATE_ON_SHELVES;
        $order2->save();
        $entryBox22 = factory(InboundOrderBox::class)->create([
            'entry_id' => $order2->id,
            'order_id' => null,
        ]);
        $entryBox22->state = InboundOrderBox::STATE_CHECKED;
        $entryBox22->save();
        factory(InboundOrderBoxItem::class)->create([
            'commodity_id' => $commodity->id,
            'box_id' => $entryBox22->id,
            'count' => 1,
            'mounted_count' => 1,
            'real_count' => 1,
        ]);
        $entryBox21 = factory(InboundOrderBox::class)->create([
            'entry_id' => $order2->id,
            'order_id' => null,
        ]);
        $entryBox21->state = InboundOrderBox::STATE_CHECKED;
        $entryBox21->save();
        factory(InboundOrderBoxItem::class)->create([
            'commodity_id' => $commodity->id,
            'box_id' => $entryBox22->id,
            'count' => 1,
            'mounted_count' => 1,
            'real_count' => 1,
        ]);



        $data = [
            "erpName" => "Other",
            'erpOrderId' => 'O' . $this->faker->randomNumber(8),
            "isTransport" => true,
            "warehouseId" => 1,
            "boxItems" => [
                [
                    "entryId" => $order->entryId,
                    "boxId" => $entryBox->id,
                ]
                ,[
                    "entryId" => $order->entryId,
                    "boxId" => $entryBox2->id,
                ],
                [
                    "entryId" => $order2->entryId,
                    "boxId" => $entryBox22->id,
                ],
            ],
            "formData" => [
                "warehouseName" => "Amazon",
                "warehouseCode" => "MEM1",
                "thirdPartOrderId" => "ddh",
                "street1" => "3292 E Holmes Rd",
                "street2" => "test2",
                "country" => "US",
                "state" => "TN",
                "city" => "Memphis",
                "postalCode" => "38118",
                "subBoxType" => true,
                "reference" => "test2"
            ],
            "packingListFileBase64" => $this->testPDFBase64,
            "invoiceFileBase64" => $this->testPDFBase64,
            "otherFileBase64" => $this->testPDFBase64
        ];
        $data['warehouseId'] = 1;
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('POST', 'api/v3/outbound-orders/transfer', $data);
        $response->assertStatus(200);
        // 断言 packing slip url 被正确写入
        $order = OutboundOrder::query()->latest('id')->first();
        // 检查字段
        $this->assertNotEmpty($order->packing_list_url, $data['packingListFileBase64']);
        $this->assertNotEmpty($order->invoice_url, $data['invoiceFileBase64']);
        $this->assertNotEmpty($order->other_url, $data['otherFileBase64']);
        $this->assertEquals($order->erp_name, $data['erpName']);
        $this->assertEquals($order->erp_order_id, $data['erpOrderId']);
        $this->assertEquals($order->is_transport, $data['isTransport']);
        $this->assertEquals($order->warehouse_id, $data['warehouseId']);
        $this->assertEquals($order->reference_1, $data['formData']['reference']);
        $this->assertEquals($order->sub_box_type, $data['formData']['subBoxType']);

        $data['boxItems'] = [
            [
                "entryId" => "123",
                "boxId" => $entryBox21->id,
            ]
        ];
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('POST', 'api/v3/outbound-orders/transfer', $data);
        $response->assertStatus(422);
        $this->assertEquals('入库单 123 无效：必须为转运单，处于上架状态，且至少包含一个未关联出库单的箱子', $response->json()['message']);

        $data['boxItems'] = [
            [
                "entryId" => "" . $order->id,
                "boxId" => $entryBox21->id,
            ]
        ];
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('POST', 'api/v3/outbound-orders/transfer', $data);
        $response->assertStatus(422);
        $this->assertEquals("入库单 ". $order->id ." 无效：必须为转运单，处于上架状态，且至少包含一个未关联出库单的箱子", $response->json()['message']);
        $order = factory(InboundOrder::class)->create(
            [
                'user_id' => 80000,
                'warehouse_id' => 1,
                'is_transport' => true
            ]
        );
        $order->state = InboundOrder::STATE_ON_SHELVES;
        $order->save();
        $entryBox = factory(InboundOrderBox::class)->create([
            'entry_id' => $order->id,
            'order_id' => null
        ]);
        $entryBox->state = InboundOrderBox::STATE_CHECKED;
        $entryBox->save();
        factory(InboundOrderBoxItem::class)->create([
            'commodity_id' => $commodity->id,
            'box_id' => $entryBox->id,
            'count' => 1,
            'mounted_count' => 1,
            'real_count' => 1,
        ]);
    }

    public function prepareData()
    {
        $order = factory(OutboundOrder::class)->create([
            'user_id' => $this->user->id,
            'warehouse_id' => 1,
            'erp_name' => User::ERP_MABANG,
            'order_type' => OutboundOrder::TYPE_TRANSFER,
            'shipping_channel_key' => 'UPS_GRD',
        ]);

        $box = factory(OutboundOrderDeliveryBox::class)->create([
            'order_id' => $order->id,
        ]);
        $bulkCommodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        factory(OutboundOrderDeliveryBoxItem::class)->create([
            'box_id' => $box->id,
            'commodity_id' => $bulkCommodity->id,
            'count' => 1,
        ]);
        factory(OrderItem::class)->create([
            'commodity_id' => $bulkCommodity->id,
            'orderable_type' => OutboundOrder::class,
            'orderable_id' => $order->id,
        ]);
        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id,
            'orderable_type' => OutboundOrder::class,
        ]);
        return $order;
    }

    /**
     * @return void
     * @group v3-show
     * @group outbound
     * 查询出库单详情 - 批量中转单 - 包含分箱数据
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
        // 断言 boxes_list 分箱明细结构
        $this->assertArrayHasKey('boxes_list', $order);
        $this->assertIsArray($order['boxes_list']);
        $this->assertArrayHasKey('itemIds', $order['boxes_list'][0]);
        $this->assertIsArray($order['boxes_list'][0]['itemIds']);
    }

}
// @codingStandardsIgnoreEnd
