<?php

namespace Tests\old\Api\V3;

use App\Commodity;
use App\InboundOrder;
use App\Services\Business\AsyncTask\ExcelReader\Service\ExcelReader;
use App\User;
use Database\Seeders\TestingSeeder;
use Database\Seeders\UsersERPNamesSeeder;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\Redis;
use Tests\old\FeatureTestCase;

// @codingStandardsIgnoreStart
class InboundOrderControllerTest extends FeatureTestCase
{
    use WithFaker;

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
     * @group v3
     * 创建头程入库单
     * /api/v3/inbound-order
     *  - POST
     */
    public function testStore()
    {
        //创建个商品
        $commodity = factory(Commodity::class)->create(['user_id' => 80000]);
        $commodity2 = factory(Commodity::class)->create(['user_id' => 80000]);
        //请求参数isOfficialShipper
        $responseData['isOfficialShipper'] = false;
        $responseData['entryType'] = 'partly';
        //随机生产运单号
        $responseData['trackingNumber'] = (string)$this->faker->randomNumber(8);
        //随机生产remark
        $responseData['remark'] = 'test';
        $responseData['isTransport'] = false;
        //随机生产箱子数据
        $responseData['boxes'] = [
            [
                'boxId' => 1,
                'items' => [
                    [
                        'commodityId'    => $commodity->id,
                        'count' => 33
                    ],
                    [
                        'commodityId'    => $commodity2->id,
                        'count' => 33
                    ]
                ]
            ],
            [
                'boxId' => 2,
                'items' => [
                    [
                        'commodityId'    => $commodity->id,
                        'count' => 33
                    ],
                    [
                        'commodityId'    => $commodity2->id,
                        'count' => 33
                    ]
                ]
            ]
        ];
        //生成一个xlsx的base64文件
        $responseData['commercialInvoiceFileBase64'] =
            base64_encode(file_get_contents(base_path('tests/old/files/import_outbound_orders.xlsx')));
        $responseData['customsFileBase64'] =
            base64_encode(file_get_contents(base_path('tests/old/files/import_outbound_orders.xlsx')));
        $responseData['packingListFileBase64'] =
            base64_encode(file_get_contents(base_path('tests/old/files/import_outbound_orders.xlsx')));
        $responseData['erpName'] = 'Other';
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('POST', 'api/v3/inbound-orders', $responseData);
        $response->assertStatus(200);
        $info = InboundOrder::query()->where('trackingNumber', $responseData['trackingNumber'])->first();
        $this->assertNotNull($info);
        $this->assertEquals($info->trackingNumber, $responseData['trackingNumber']);
        $this->assertEquals($info->remark, $responseData['remark']);
        $this->assertEquals($info->entry_type, $responseData['entryType']);

        $responseData['trackingNumber'] = (string)$this->faker->randomNumber(8);
        $responseData['isTransport'] = false;
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('POST', 'api/v3/inbound-orders', $responseData);
        $response->assertStatus(200);
        $info = InboundOrder::query()->where('trackingNumber', $responseData['trackingNumber'])->first();
        $this->assertNotNull($info);
        $this->assertEquals($info->trackingNumber, $responseData['trackingNumber']);
        $this->assertEquals($info->remark, $responseData['remark']);
        $this->assertEquals($info->entry_type, $responseData['entryType']);

        // 整柜类型成功
        $responseData['entryType'] = 'full';
        $responseData['loadType'] = InboundOrder::LOAD_TYPE_PALLET;
        $responseData['trackingNumber'] = (string)$this->faker->randomNumber(8);
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('POST', 'api/v3/inbound-orders', $responseData);
        $response->assertStatus(200);

        $info = InboundOrder::query()->where('trackingNumber', $responseData['trackingNumber'])->first();
        $this->assertNotNull($info);
        $this->assertEquals($info->trackingNumber, $responseData['trackingNumber']);
        $this->assertEquals($info->remark, $responseData['remark']);
        $this->assertEquals($info->entry_type, $responseData['entryType']);
        $this->assertEquals($info->load_type, $responseData['loadType']);

        // 整柜类型失败 - loadType不传
        unset($responseData['loadType']);
        $responseData['trackingNumber'] = (string)$this->faker->randomNumber(8);
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('POST', 'api/v3/inbound-orders', $responseData);
        $response->assertExactJson([
            'code'    => 400,
            'message' => '发货类型为「整柜」时，装载类型必填',
        ]);

        // 整柜类型失败 - loadType 传错
        $responseData['loadType'] = 'dsfds';
        $responseData['trackingNumber'] = (string)$this->faker->randomNumber(8);
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('POST', 'api/v3/inbound-orders', $responseData);
        $response->assertExactJson([
            'code'    => 400,
            'message' => '选定的装载类型是无效的',
        ]);

        unset($responseData['loadType']);
        $responseData['entryType'] = 'partly';

        //上传错误类型的文件
        $responseData['commercialInvoiceFileBase64'] =
            base64_encode(file_get_contents(base_path('tests/old/files/ChargeManager/BulkOutboundOrder.csv')));
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('POST', 'api/v3/inbound-orders', $responseData);
        $response->assertStatus(400);
        //\u4e0d\u652f\u6301\u7684\u6587\u4ef6\u7c7b\u578b
        $message = $response->json('message');
        $this->assertStringContainsString('商业发票必须是 xlsx或xls 文件的合法 Base64 编码', $message);

        //不传erpName
        $responseData['trackingNumber'] = (string)$this->faker->randomNumber(8);
        $responseData['erpName'] = '';
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('POST', 'api/v3/inbound-orders', $responseData);
        $response->assertStatus(400);
        //不支持的发货类型，请核对
        $responseData['erpName'] = 'Other';
        $responseData['entryType'] = 'test';
        $responseData['isOfficialShipper'] = false;
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('POST', 'api/v3/inbound-orders', $responseData);
        $response->assertStatus(400);
        $resMessage = $response->json('message');
        $this->assertStringContainsString('发货类型必需是partly,express,full', $resMessage);
        //不传boxes
        $responseData['erpName'] = 'Other';
        $responseData['boxes'] = [];
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('POST', 'api/v3/inbound-orders', $responseData);
        $response->assertStatus(400);
    }

    /**
     * User: Yan
     * DateTime: 2024/12/19
     * @return void
     * 更新入库单
     * @group v3
     */
    public function testUpdate()
    {
        //创建一个入库单
        $inboundOrder = factory(InboundOrder::class)->create(['trackingNumber' => 80000, 'state' => InboundOrder::STATE_DRAFT]);
        //创建一个产品
        $commodity = factory(Commodity::class)->create(['user_id' => 80000]);
        $commodity2 = factory(Commodity::class)->create(['user_id' => 80000]);
        //更新入库单
        $responseData['trackingNumber'] = (string)$this->faker->randomNumber(8);
        $responseData['isTransport'] = false;
        $responseData['entryType'] = 'partly';
        $responseData['remark'] = 'test';
        $responseData['boxes'] = [
            [
                'boxId' => 1,
                'items' => [
                    [
                        'commodityId'    => $commodity->id,
                        'count' => 33
                    ],
                    [
                        'commodityId'    => $commodity2->id,
                        'count' => 33
                    ]
                ]
            ],
            [
                'boxId' => 2,
                'items' => [
                    [
                        'commodityId'    => $commodity->id,
                        'count' => 33
                    ],
                    [
                        'commodityId'    => $commodity2->id,
                        'count' => 33
                    ]
                ]
            ]
        ];
        $responseData['commercialInvoiceFileBase64'] =
            base64_encode(file_get_contents(base_path('tests/old/files/import_outbound_orders.xlsx')));
        $responseData['customsFileBase64'] =
            base64_encode(file_get_contents(base_path('tests/old/files/import_outbound_orders.xlsx')));
        $responseData['packingListFileBase64'] =
            base64_encode(file_get_contents(base_path('tests/old/files/import_outbound_orders.xlsx')));
        $responseData['erpName'] = 'Other';
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('PUT', 'api/v3/inbound-orders/' . $inboundOrder->entryId, $responseData);
        $response->assertStatus(400);
        $responseMessage = $response->json('message');
        $this->assertStringContainsString('是否至美通承运必需填写', $responseMessage);
        $responseData['isOfficialShipper'] = false;
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('PUT', 'api/v3/inbound-orders/' . $inboundOrder->entryId, $responseData);
        $response->assertStatus(200);

        $info = InboundOrder::query()->where('trackingNumber', $responseData['trackingNumber'])->first();
        $this->assertNotNull($info);
        $this->assertEquals($info->trackingNumber, $responseData['trackingNumber']);
        $this->assertEquals($info->remark, $responseData['remark']);
        $this->assertEquals($info->entry_type, $responseData['entryType']);
        //上传错误类型的文件
        $responseData['commercialInvoiceFileBase64'] =
            base64_encode(file_get_contents(base_path('tests/old/files/ChargeManager/BulkOutboundOrder.csv')));
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('POST', 'api/v3/inbound-orders', $responseData);
        $response->assertStatus(400);
        //\u4e0d\u652f\u6301\u7684\u6587\u4ef6\u7c7b\u578b
        $message = $response->json('message');
        $this->assertStringContainsString('商业发票必须是 xlsx或xls 文件的合法 Base64 编码', $message);
        $responseData['commercialInvoiceFileBase64'] =
            base64_encode(file_get_contents(base_path('tests/old/files/import_outbound_orders.xlsx')));
        //不传erpName
        $responseData['trackingNumber'] = (string)$this->faker->randomNumber(8);
        $responseData['erpName'] = '';
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('POST', 'api/v3/inbound-orders', $responseData);
        $response->assertStatus(400);
        //错误的erpName
        $responseData['erpName'] = 'test';
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('POST', 'api/v3/inbound-orders', $responseData);
        $response->assertStatus(400);
        $resMessage = $response->json('message');
        $this->assertStringContainsString('客户 80000 未开通该ERP, 请联系客服', $resMessage);
        //订单不存在，请核对
        $responseData['erpName'] = 'Other';
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('PUT', 'api/v3/inbound-orders/1', $responseData);
        $response->assertStatus(422);
        $message = $response->json('message');
        $this->assertStringContainsString('订单不存在，请核对', $message);
        //不支持的发货类型，请核对
        $responseData['erpName'] = 'Other';
        $responseData['entryType'] = 'test';
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('POST', 'api/v3/inbound-orders', $responseData);
        $response->assertStatus(400);
        $resMessage = $response->json('message');
        $this->assertStringContainsString('发货类型必需是partly,express,full', $resMessage);
        //不传boxes
        $responseData['erpName'] = 'Other';
        $responseData['boxes'] = [];
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('POST', 'api/v3/inbound-orders', $responseData);
        $response->assertStatus(400);
    }

    /**
     * 查询入库单列表
     * /api/v3/inbound-orders
     * - GET
     * - query
     * @group v3
     */
    public function testShow()
    {
        //查询详情错误的id
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('GET', 'api/v3/inbound-orders/1', ['erpName' => 'Other']);
        $response->assertStatus(422);
        $message = $response->json('message');
        $this->assertStringContainsString('入库单不存在', $message);
        //创建一个入库单
        $inboundOrder = factory(InboundOrder::class)->create(['trackingNumber' => 80000]);
        //创建入库单的boxes
        $inboundOrder->boxes()->create([
            'boxId' => 1,
            'items' => [
                [
                    'id'    => 1,
                    'count' => 33
                ],
                [
                    'id'    => 2,
                    'count' => 33
                ]
            ]
        ]);
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('GET', 'api/v3/inbound-orders/' . $inboundOrder->entryId, ['erpName' => 'Other']);
        $response->assertStatus(200);
        $data = $response->json('data');
        $this->assertEquals($data['trackingNumber'], $inboundOrder->trackingNumber);
        $this->assertEquals($data['remark'], $inboundOrder->remark);
        //不存在的erpName
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('GET', 'api/v3/inbound-orders/' . $inboundOrder->entryId, ['erpName' => 't']);
        //客户 80000 未开通该ERP, 请联系客服
        $response->assertStatus(400);
        $message = $response->json('message');
        $this->assertStringContainsString('客户 80000 未开通该ERP, 请联系客服', $message);
        //不传
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('GET', 'api/v3/inbound-orders/' . $inboundOrder->entryId, []);
        $response->assertStatus(400);
    }

    /**
     * 查询入库单列表 limit不能超过 100
     * /api/v3/inbound-orders
     */
    public function testIndexLimit()
    {
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('GET', 'api/v3/inbound-orders', ['erpName' => 'Other', 'limit' => 101]);
        $response->assertStatus(400);
        $responseData = json_decode($response->content(), true);
        $this->assertEquals('limit参数最大值为100', $responseData['message']);
    }

    /**
     * User: Yan
     * DateTime: 2024/12/12
     * 查询入库单列表
     * @group v3
     */
    public function testIndex()
    {
        //创建一个入库单
        $inboundOrder = factory(InboundOrder::class)->create(['warehouse_id' => 1, 'user_id' => 80000, 'is_official_shipper' => false, 'entry_type' => 'partly', 'trackingNumber' => 80000]);
        $inboundOrder2 = factory(InboundOrder::class)->create(['warehouse_id' => 1, 'user_id' => 80000, 'is_official_shipper' => false, 'entry_type' => 'partly', 'trackingNumber' => 80001]);
        $inboundOrder3 = factory(InboundOrder::class)->create(['warehouse_id' => 1, 'user_id' => 80000, 'is_official_shipper' => true, 'entry_type' => 'partly', 'trackingNumber' => 80003]);
        //创建入库单的boxes
        $inboundOrder->boxes()->create([
            'boxId' => 1,
            'items' => [
                [
                    'id'    => 1,
                    'count' => 33
                ],
                [
                    'id'    => 2,
                    'count' => 33
                ]
            ]
        ]);
        $responseData = [
            'erpName'  => 'Other',
            'state'    => InboundOrder::STATE_DRAFT,
            'multiEntryIds' => "$inboundOrder->entryId,$inboundOrder2->entryId,$inboundOrder3->entryId",
            'isOfficialShipper' => false,
            'entryType' => 'partly',
            'createdAtDateRange' => date('Y-m-d', strtotime('-1 day')) . ' - ' . date('Y-m-d'),
            'warehouseId' => 1
        ];
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('GET', 'api/v3/inbound-orders', $responseData);
        $response->assertStatus(200);
        $data = $response->json('data.data');
        $this->assertEquals(count($data), 3);

        $responseData['multiEntryIds'] = $inboundOrder->entryId;
        $responseData['entryType'] = 'partly';
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('GET', 'api/v3/inbound-orders', $responseData);
        $response->assertStatus(200);
        $data = $response->json('data.data');
        $this->assertEquals(count($data), 1);

        unset($responseData['multiEntryIds']);
        $responseData['multiTrackingNumbers'] = "$inboundOrder2->trackingNumber,$inboundOrder->trackingNumber";
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('GET', 'api/v3/inbound-orders', $responseData);
        $response->assertStatus(200);
        $data = $response->json('data.data');
        $this->assertEquals(count($data), 2);


        $redData = [
            'erpName'  => 'Other',
            'state'    => InboundOrder::STATE_DRAFT,
            'multiEntryIds' => "$inboundOrder->entryId,$inboundOrder2->entryId,$inboundOrder3->entryId",
            'entryType' => 'partly',
            'multiTrackingNumbers' => "80000",
            'createdAtDateRange' => date('Y-m-d', strtotime('-1 day')) . ' - ' . date('Y-m-d'),
            'warehouseId' => 1,
            'filterZeroBoxEntry' => true,
            'isTransport' => true,
            'isOfficialShipper' => true
        ];
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('GET', 'api/v3/inbound-orders', $redData);
        $response->assertStatus(200);
        $data = $response->json('data.data');
        $this->assertEquals(count($data), 0);

        $redData['isOfficialShipper'] = false;
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('GET', 'api/v3/inbound-orders', $redData);
        $response->assertStatus(200);
        $data = $response->json('data.data');
        $this->assertEquals(count($data), 0);

        //不传erpName
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('GET', 'api/v3/inbound-orders', [
            'multiTrackingNumbers' => "$inboundOrder->entryId,$inboundOrder2->entryId,$inboundOrder3->entryId"
        ]);
        $response->assertStatus(400);
        $this->assertEquals($response->json('message'), 'ERP名称必须填写');

        //不传entryId
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('GET', 'api/v3/inbound-orders', [
            'erpName' => 'Other'
        ]);
        $response->assertStatus(200);
        $data = $response->json('data.data');
        $this->assertEquals(count($data), 3);
        //错误的erpName
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('GET', 'api/v3/inbound-orders', [
            'erpName' => 'test'
        ]);
        $response->assertStatus(400);
        $responseData = json_decode($response->content(), true);
        $this->assertEquals('客户 80000 未开通该ERP, 请联系客服', $responseData['message']);
    }

    /**
     * 作废入库单
     * /api/v3/inbound-orders/{entryId}
     * entryId
     * @group v3
     */
    public function testDestroy()
    {
        //创建一个入库单
        $inboundOrder = factory(InboundOrder::class)->create(['trackingNumber' => 80000]);
        //作废
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('DELETE', 'api/v3/inbound-orders/' . $inboundOrder->entryId, ['erpName' => 'Other']);
        $response->assertStatus(200);
        $info = InboundOrder::query()->where('entryId', $inboundOrder->entryId)->first();
        $this->assertNull($info);
        //不传erpName
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('DELETE', 'api/v3/inbound-orders/' . $inboundOrder->entryId, []);
        $response->assertStatus(400);
        //不存在的入库单
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('DELETE', 'api/v3/inbound-orders/1', ['erpName' => 'Other']);
        $response->assertStatus(422);
        $message = $response->json('message');
        $this->assertStringContainsString('入库单不存在', $message);
    }

    /**
     * 查询入库单列表 - 已删除的订单 state=deleted
     * User: Yan
     * @group v3
     */
    public function testIndexDeleted()
    {
        //创建一个入库单
        $inboundOrder = factory(InboundOrder::class)->create(['warehouse_id' => 1, 'user_id' => 80000, 'is_official_shipper' => false, 'entry_type' => 'partly', 'trackingNumber' => 80000]);
        //创建入库单的boxes
        $inboundOrder->boxes()->create([
            'boxId' => 1,
            'items' => [
                [
                    'id'    => 1,
                    'count' => 33
                ],
                [
                    'id'    => 2,
                    'count' => 33
                ]
            ]
        ]);
        // 作废
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('DELETE', 'api/v3/inbound-orders/' . $inboundOrder->entryId, ['erpName' => 'Other']);
        $response->assertStatus(200);
        $responseData = [
            'erpName'  => 'Other',
            'multiEntryIds' => "$inboundOrder->entryId",
            "state" => InboundOrder::SHOW_STATE_DELETED
        ];
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('GET', '/api/v3/inbound-orders', $responseData);
        $response->assertStatus(200);
        $response->assertJsonFragment([
            'state' => InboundOrder::SHOW_STATE_DELETED
        ]);

        // 查询详情
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('GET', 'api/v3/inbound-orders/' . $inboundOrder->entryId, ['erpName' => 'Other']);
        $response->assertStatus(200);
        $data = $response->json('data');
        $this->assertEquals($data['trackingNumber'], $inboundOrder->trackingNumber);
        $this->assertEquals($data['state'], InboundOrder::SHOW_STATE_DELETED);
    }

    /**
     * test 创建入库单 - 错误的 base64
     * @group v3
     */
    public function testStoreErrorBase64()
    {
        //创建个商品
        $commodity = factory(Commodity::class)->create(['user_id' => 80000]);
        $commodity2 = factory(Commodity::class)->create(['user_id' => 80000]);
        //请求参数isOfficialShipper
        $responseData['isOfficialShipper'] = false;
        $responseData['entryType'] = 'partly';
        //随机生产运单号
        $responseData['trackingNumber'] = (string)$this->faker->randomNumber(8);
        //随机生产remark
        $responseData['remark'] = 'test';
        $responseData['isTransport'] = false;
        //随机生产箱子数据
        $responseData['boxes'] = [
            [
                'boxId' => 1,
                'items' => [
                    [
                        'commodityId'    => $commodity->id,
                        'count' => 33
                    ],
                    [
                        'commodityId'    => $commodity2->id,
                        'count' => 33
                    ]
                ]
            ],
            [
                'boxId' => 2,
                'items' => [
                    [
                        'commodityId'    => $commodity->id,
                        'count' => 33
                    ],
                    [
                        'commodityId'    => $commodity2->id,
                        'count' => 33
                    ]
                ]
            ]
        ];
        //生成一个xlsx的base64文件
        $responseData['customsFileBase64'] =
            base64_encode(file_get_contents(base_path('tests/old/files/import_outbound_orders.xlsx')));
        $responseData['packingListFileBase64'] =
            base64_encode(file_get_contents(base_path('tests/old/files/import_outbound_orders.xlsx')));
        $responseData['erpName'] = 'Other';
        //错误的base64
        $responseData['commercialInvoiceFileBase64'] = "JVBERi0xLjQKMSAwIG9iago8PAovVHlwZSAvQ2F0YWxvZwovUGFnZXMgMyAwIFIKPj4KZW5kb2JqCjIgMCBvYmoKPDwKL1R5cGUgL091dGxpbmVzCi9Db3VudCAwCj4+CmVuZG9iagozIDAgb2JqCjw8Ci9UeXBlIC9QYWdlcwovQ291bnQgMQovS2lkcyBbMTggMCBSXQo+PgplbmRvYmoKNCAwIG9iagpbL1BERiAvVGV4dCAvSW1hZ2VCIC9JbWFnZUMgL0ltYWdlSV0KZW5kb2JqCjUgMCBvYmoKPDwKL1R5cGUgL0ZvbnQKL1N1YnR5cGUgL1R5cGUxCi9CYXNlRm9udCAvSGVsdmV0aWNhCi9FbmNvZGluZyAvTWFjUm9tYW5FbmNvZGluZwo+PgplbmRvYmoKNiAwIG9iago8PAovVHlwZSAvRm9udAovU3VidHlwZSAvVHlwZTEKL0Jhc2VGb250IC9IZWx2ZXRpY2EtQm9sZAovRW5jb2RpbmcgL01hY1JvbWFuRW5jb2RpbmcKPj4KZW5kb2JqCjcgMCBvYmoKPDwKL1R5cGUgL0ZvbnQKL1N1YnR5cGUgL1R5cGUxCi9CYXNlRm9udCAvSGVsdmV0aWNhLU9ibGlxdWUKL0VuY29kaW5nIC9NYWNSb21hbkVuY29kaW5nCj4+CmVuZG9iago4IDAgb2JqCjw8Ci9UeXBlIC9Gb250Ci9TdWJ0eXBlIC9UeXBlMQovQmFzZUZvbnQgL0hlbHZldGljYS1Cb2xkT2JsaXF1ZQovRW5jb2RpbmcgL01hY1JvbWFuRW5jb2RpbmcKPj4KZW5kb2JqCjkgMCBvYmoKPDwKL1R5cGUgL0ZvbnQKL1N1YnR5cGUgL1R5cGUxCi9CYXNlRm9udCAvQ291cmllcgovRW5jb2RpbmcgL01hY1JvbWFuRW5jb2RpbmcKPj4KZW5kb2JqCjEwIDAgb2JqCjw8Ci9UeXBlIC9Gb250Ci9TdWJ0eXBlIC9UeXBlMQovQmFzZUZvbnQgL0NvdXJpZXItQm9sZAovRW5jb2RpbmcgL01hY1JvbWFuRW5jb2RpbmcKPj4KZW5kb2JqCjExIDAgb2JqCjw8Ci9UeXBlIC9Gb250Ci9TdWJ0eXBlIC9UeXBlMQovQmFzZUZvbnQgL0NvdXJpZXItT2JsaXF1ZQovRW5jb2RpbmcgL01hY1JvbWFuRW5jb2RpbmcKPj4KZW5kb2JqCjEyIDAgb2JqCjw8Ci9UeXBlIC9Gb250Ci9TdWJ0eXBlIC9UeXBlMQovQmFzZUZvbnQgL0NvdXJpZXItQm9sZE9ibGlxdWUKL0VuY29kaW5nIC9NYWNSb21hbkVuY29kaW5nCj4+CmVuZG9iagoxMyAwIG9iago8PAovVHlwZSAvRm9udAovU3VidHlwZSAvVHlwZTEKL0Jhc2VGb250IC9UaW1lcy1Sb21hbgovRW5jb2RpbmcgL01hY1JvbWFuRW5jb2RpbmcKPj4KZW5kb2JqCjE0IDAgb2JqCjw8Ci9UeXBlIC9Gb250Ci9TdWJ0eXBlIC9UeXBlMQovQmFzZUZvbnQgL1RpbWVzLUJvbGQKL0VuY29kaW5nIC9NYWNSb21hbkVuY29kaW5nCj4+CmVuZG9iagoxNSAwIG9iago8PAovVHlwZSAvRm9udAovU3VidHlwZSAvVHlwZTEKL0Jhc2VGb250IC9UaW1lcy1JdGFsaWMKL0VuY29kaW5nIC9NYWNSb21hbkVuY29kaW5nCj4+CmVuZG9iagoxNiAwIG9iago8PAovVHlwZSAvRm9udAovU3VidHlwZSAvVHlwZTEKL0Jhc2VGb250IC9UaW1lcy1Cb2xkSXRhbGljCi9FbmNvZGluZyAvTWFjUm9tYW5FbmNvZGluZwo+PgplbmRvYmoKMTcgMCBvYmogCjw8Ci9DcmVhdGlvbkRhdGUgKEQ6MjAwMykKL1Byb2R1Y2VyIChGZWRFeCBTZXJ2aWNlcykKL1RpdGxlIChGZWRFeCBTaGlwcGluZyBMYWJlbCkNL0NyZWF0b3IgKEZlZEV4IEN1c3RvbWVyIEF1dG9tYXRpb24pDS9BdXRob3IgKENMUyBWZXJzaW9uIDUxMjAxMzUpCj4+CmVuZG9iagoxOCAwIG9iago8PAovVHlwZSAvUGFnZQ0vUGFyZW50IDMgMCBSCi9SZXNvdXJjZXMgPDwgL1Byb2NTZXQgNCAwIFIgCiAvRm9udCA8PCAvRjEgNSAwIFIgCi9GMiA2IDAgUiAKL0YzIDcgMCBSIAovRjQgOCAwIFIgCi9GNSA5IDAgUiAKL0Y2IDEwIDAgUiAKL0Y3IDExIDAgUiAKL0Y4IDEyIDAgUiAKL0Y5IDEzIDAgUiAKL0YxMCAxNCAwIFIgCi9GMTEgMTUgMCBSIAovRjEyIDE2IDAgUiAKID4+Ci9YT2JqZWN0IDw8IC9iYXJjb2RlMCAyMCAwIFIKPj4KPj4KL01lZGlhQm94IFswIDAgMjg4IDQzMl0KL1RyaW1Cb3hbMCAwIDI4OCA0MzJdCi9Db250ZW50cyAxOSAwIFIKL1JvdGF0ZSAwPj4KZW5kb2JqCjE5IDAgb2JqCjw8IC9MZW5ndGggMjU2OAovRmlsdGVyIFsvQVNDSUk4NURlY29kZSAvRmxhdGVEZWNvZGVdIAo+PgpzdHJlYW0KR2F0VTZtck9gJiZjUjU4ciIjN1woUlFZVFY6RyErbyFeRWBNaHFKZDUhbV1mKEUvZU0qQFMlWlVpJCwtNE9TUj9nRiE8L2I6dG10NUMtQi0KNmI9a2pEWHE/LkVQXFY4KytqI1stPlAkPi5IWVcubXA7UTJAa2hmJlk4Lj9OPSYjRVZiK3BpdHI1QFA9MlIoWGxQN0NXT11qa11MPW9HaTkKQFRMNXFOJik2ITBLKU1dQGdQSDcidThrdCZaXFw4b0QmK1lvdW06XVgrKVtcPGVEQUVoSmcramhNbz5MNW0jNGciUVtldGoxZyVoQj9vRTcKZmorSUdpVEReWWYnUGZoZG1nSTFWRlM9ZnJvVihGU0tXWVgpJT8hb0hkS1BjKWw1Ly9gdSRKJShtPUEmQDImKDc7NERGRm5WJFI7Lyp0QicKSz8xV3Q+Rmc5OFZ1JTFSNSliLG5BV2s+ZFE3Nk8uaFNkOSZlO0E3XltyISQlbzo7YigiV0RmRmJZZDxeOXQyNzldUjUhSFw4T2RbR0sqKCEKJGctTyMiJ0QqZlMuM2BaV2ZNZlRIYjhoP3E5ZWBIWXI6OykmPmdvMiMxZW5KO3JZWilEalg6K0lDakVALCwpQnMlVk4hPiUzWjhxVi46WjUKLT5xQkRhWzBLSG5vcjFjTzNVZVw5NyNmJmZfR0V1OktKVyZyVEQ1SWZDLXUtVjZNV2NuKWhhSGAsa0pIak5KU3I9JUUvLWQ+S3JlYVJALG4KUnRkNlQ8Y0EhPj5yaChLRipiJjhobFk9IiI8JzA/LE5Gc0FIW0c7PU0yLkxDVTprJ1tLOU9iX2onZyc5am5cMz0jT0pCaWAuXnBTcTwkTisKb25QJj1uYWpBQklfPk9XTmNfOSc0MW4hKVJzOSMqI1A2TS8+RnJNZzRhQ1U+a0dMQz5xRU1QPFJyMSNyOmxBIylXLiNYNmwmTEcoOz1cMCYKYzEoRG5vKDtTPEhhRVg+TTttL09KPHJbJGFMVWs/J1wpaSdbJE4wWlFWWjBgakVcbillMFxkTCE+O1c9LHB1U0QnOiVcXEpYTlNhKCpmOzQKVEpgY2QmUiJGUDlvZVgvWFlUSjRtNSt1XEJoL3E6KjBONGpkJGEiMC8xYzBjTSlYUjJBS2VvYU5KMClCWkMkVmJIVCMqa3EhLmgqczFaNUkKLW5BPmFWJzhMOm9XNnI9alNAdDc9NkIjO2oraCFGWS4rK19EXz9uMD9Ibz80Sk8/ZUBvIVYoUl5WOmMlNl1gWlticSwqJ0NVT0dzOy0nPT8KPFtuNSojZHA5ZWJVaD9Ebyc6XzhlNiVkJlc0OWNDJSc4WTRKalZgU24/JCQjLks3IkclalkoRUc8VzlOODwqcUhVcSJfNTtOR0UmOG5mXlQKMFVJaDs2W1NYSFZvQE5NaGQtOU9xPkhSOUxTI0I0aCYpImtlaUM4LWNHOnNVJlomW2pLbTtFL2pcWSU1S2NcbDhyYFRoK1A6Si05LisnOjgKLDRHTypkMz1wSVo3X1VLOGoiblFWT00yUmBGME0vT25tSzA7VkshRXE9bldDbkhlSThKbDMwcVZHTiNQMkY4Si9daF9qMyVJQXVDUStzWFIKJXFXb2NALUZQQElGPUVcaXMnV20pV25SYjg2dVNcZ0NtUUZccTdHNDAnJEVkUTloO2ArJD86JGtHQUgmOmFPXTcncEhZIUshUCNKV2M7PDEKbUVlM2NhJFBrMz5ZTCEjSmgjUGAxblpJUzNRJmRPZUooJnJDPj5LSDcmUToyNCo4ZmpvbiUnIzIoMWxbalE+YFk0cFQrUWhbcmZJIzV0PV8KbnFMKSslMmVRdTtyXj4pSnFIXkFgTkUhNjZnPXVYRS5dKCY8Z0hVTF1MMWZCU3RIdVxXIkJASEIqTFxCOCNJWkhoLS9oQzZUYSFeQS1wS2sKUlBGJlxHKVtGdCpVNCNGN0JtK29QLEswKjIvWkFpLW1kKUhVJWg5bmxOc1MxSzddOFdPNWNzTUsvaGNbOzJsTTBVbSFHNzBqcS0ycChELCIKKVxuVTdxYjleUmM4S0s4JSpnUCpiLDRuTm1ZLSFSZilRPEssQTRuNltsdCVcbilyMSlFMy1qTEEiIU1PRiY5bWtdOTZwZVcpPS0oSiR1Q1oKO1U2aSsxdDJMOC5ZWWM9KSs+PzU0dCJVSFVgKTMyJ14tKE4nYWFSczZYU2AvbmNqJjg8MUg4cjd0NC9UYG5uXztFTUpRYkRHSk1PTG9tPkQKZjxAL2Bfa01DOT9oUHA8X0sqOF8uY0A5JDRHbG1CJj9Gb2dja1RPXTduJ1xUQGItazpWJjlWLDpKdWxjMic3VEZNWl0sMHBoSTopQ11GXGoKRFNBbj9HbVFHXiNdJmU3P1N1YE5HVHE1KCRCRylcYGokbigkVDlQSmBoUzI6Wl0hWGdaMmtwW1YxLV1mIVhdbEVHTjJgNkA2czQ3IXNwamcKJ1kzWExXZSRxLShbVTJqNmQySVlqTFJ0Nl5nVSkmYTApKjJlSENZTzc5Li0zOy9tKFBGZy5wVkRNPiowVU9qW3BTT182LUhtN2tMUG11WVoKL1dCITcoZSsqRVZ1OWUkIXNeK3VSUUNaKVNqVykpcDhHaWZMLGg8N0BULnVNPW8tX2klSCptLWIpXE9EQWgjKitEcUY7LENZWi06NUA5RVQKN2lsOixtXF44Lm9LRVVGVVdsSFEyaloucGwpcHJsMyo4IUM5cXNBIkFdRl1zbDZZKmZFN0JETylVIUA6KipcTjNxaz5SdVZ1XjFvRF9kRDgKUG43SjM/ZSlxaDs8Nm5AMyRkUlRmRj5UNGZWa0RqOVRtQGIpZlpkb1khTmtAPCQrbldpZTZMSVxeWFdYX01zO2ZjJyhIM29SLEhbQVlUSEsKPUpuLiFEQTNtRThbZ1FsIShUSl9SbCJkN1cjVGg2ZFE7OyZKPjM8OmEmcTEiQFo6LSg3dCI1TEUpYChTb2loZD9QLm0jJy5ibl4pTWJZRlYKLWZUc15GQ1YmXk5WV3JFQGdRTEFbdV9dUlxxN0ExVVNedSRwRzE9VTpETCNfa2lPJjYyO2JXUDJRUjYoL04+Z0s/PzckJ0UqbWtebyFiZjcKOyFcQVE7LUclLSo/V1xmZiI3byJYTi5OKm4nNFIiMGpjP01rJz5RKzFzaj5WRSl1QmltY3A3Yj1hT0w7ZGVTVmcqJS5QN0hqQTomLSddJkgKQyZbQm9RVTAza01XY1VScEpTX3NqNShdYWFVbSh1Plg/Pm1jYyhgIW1zbGE3V2BObj9IYjYjYGwoPz4hLTFAVktUIkRoMy9JI1tQbV8zLD4KRFNVQCNgYXQwQjFvKVouMnApMDgwaDUrY0srMjdLMmpdU1YxQCkuQVhJb04kUlItRik3by1rKH4+CmVuZHN0cmVhbQplbmRvYmoKMjAgMCBvYmoKPDwgL1R5cGUgL1hPYmplY3QKL1N1YnR5cGUgL0ltYWdlCi9XaWR0aCAyOTQKL0hlaWdodCA1OAovQ29sb3JTcGFjZSAvRGV2aWNlR3JheQovQml0c1BlckNvbXBvbmVudCA4Ci9MZW5ndGggMTE2OQovRmlsdGVyIFsvQVNDSUk4NURlY29kZSAvRmxhdGVEZWNvZGVdCj4+c3RyZWFtCkdiIi9jZ1EoPksjWG5MZ1Q8OyRBZS0xJmxHb0gtOE9PYSVNMk1TNWElJ1wmQXFxUVMhKyRCUkxpSGFWUGtHcnB0b0Q5TmclalNIS0hfNks+CjJcMSgoPFFQQzo8Oi07YWRsM0pjVzltYTc9aig1QWVYUTQiKjlANiRbP1IhKmhicl9wViguXjVaTWtRKG1jMy07OURWWWtnIkhEOV5sRUJZClJab2RzIyRcTW9GZWk6cFspJ2csVitZTU9oNS1wKlJNSTpPLEZzS1Iscz8oK1JRViQqLWxjY240Q1RWZ2FAT0VsM0coKm45KWklVSg4RiRkClk3UTtQZFNkWUguNkppVk5TL24sV2w3QC85MGNyVzFYTVdjQ0JXSCFJRSUiajdEMHVWPE1lYm87dFNPYzk1LGhcVjt1dGJqXTM7akZmcyIlCjthW3Q5UGc1KFlfJERwOy0oLjc4QVtnYkRRU2tEMWBYaixFXUlKJXNCZHFsNmpTW3MqLkdlTGQkNGtHPUVeQUJUTWEqRkdPZStBViFbdG8qCj9SIXUrR0tcSTs5ajAuXDs1QGNqVG1KND9WMGVGbisnIkpnXmpTYCpfWV1IKFRGbTUuT0UsR24xRipRdGEtP1IobVJpYzdRXHUwUlBRZC5ACipfVTJyPyksbihQZW9Hcilbc1pTakA3Z3ExdDsmWz9PX2JkS2U6M2xNWz5VXGJWRytzOmBAJ2taRUo9I2FtKWMtOShzYDo1WlgvLTkkO28lClE+RDhGZXVjLmhJKyszOThYcTpeUnM8ajgxQFYsXjIhZHI5Jm9nI2NWNTg6IVAhblM9cE0sdCJucXFYb2ljSlE+MWVcRE9kKDJeVkwlQDpAClBmZl9nVVNLPjdZXGY9LDgrVk8lbmQjQTMuNHFDblBpQUZnS0pHMCs6RSgkWiElak85QChwKzJUUkFLSDxlJkk+SFVKOmdUIjdlaUNBQFhzCllRX21lX3NMPyo4ZiZwIio5VyhCUWMzU3RSUiFCWj1sS1xKRSleJSEqXEU6LClTTzRVRD9WbGw+RFE0KVptX3JtLVF0Lj5WMCVvIWtPbT9QClhuSCQqOUAuXlxSJTdpRSM3Ryk9SXAiYnUvWiM6Y1MhJUg5TSosQlRLaWdBYUVaNioiOiVQQEJdT05wQ0xzKmZSQEYkXjhgaCRjVVJmZV1vCi03S3RFRDQuJWYuVTVTPWtwZSJJZzhXTjM5XDFxJ20vYVxlWCI4ODNYPlI3WlM8MVhlPi9PMD4sZElkNVgscEJiS21RWztsYE1lOFYwJiwnClxIRjlGa0NcNksxX2csNiozSDA4Uy1QMUU0RC1AanAubSI8L050TDIhMDNyLy06WUQ8XjNicDtbJDpQJVYjczpkLmZKS11MTWg4Y1EhXGtUCjdhJWQkNDpRWC9VYVUuXmNfQU9SMF50bzFcXyo1LDNBTjRgVjAldDhfSS1NNDcxajtLM0gzWGpZXGEpIiowaUhdcEQsVGFiMTgoIjVgJUA3CmA1OE07aE1pJmswI1N1LUJkcyEwVjEhZkJJSzVNNy5DQn4+CmVuZHN0cmVhbQplbmRvYmoKeHJlZgowIDIxCjAwMDAwMDAwMDAgNjU1MzUgZiAKMDAwMDAwMDAwOSAwMDAwMCBuIAowMDAwMDAwMDU4IDAwMDAwIG4gCjAwMDAwMDAxMDQgMDAwMDAgbiAKMDAwMDAwMDE2MiAwMDAwMCBuIAowMDAwMDAwMjE0IDAwMDAwIG4gCjAwMDAwMDAzMTIgMDAwMDAgbiAKMDAwMDAwMDQxNSAwMDAwMCBuIAowMDAwMDAwNTIxIDAwMDAwIG4gCjAwMDAwMDA2MzEgMDAwMDAgbiAKMDAwMDAwMDcyNyAwMDAwMCBuIAowMDAwMDAwODI5IDAwMDAwIG4gCjAwMDAwMDA5MzQgMDAwMDAgbiAKMDAwMDAwMTA0MyAwMDAwMCBuIAowMDAwMDAxMTQ0IDAwMDAwIG4gCjAwMDAwMDEyNDQgMDAwMDAgbiAKMDAwMDAwMTM0NiAwMDAwMCBuIAowMDAwMDAxNDUyIDAwMDAwIG4gCjAwMDAwMDE2MjIgMDAwMDAgbiAKMDAwMDAwMTk2MyAwMDAwMCBuIAowMDAwMDA0NjIzIDAwMDAwIG4gCnRyYWlsZXIKPDwKL0luZm8gMTcgMCBSCi9TaXplIDIxCi9Sb290IDEgMCBSCj4+CnN0YXJ0eHJlZgo1OTc5CiUlRU9GCg==";
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('POST', 'api/v3/inbound-orders', $responseData);
        $response->assertStatus(400);
        //错误的base64提示
        $message = $response->json('message');
        //不支持的文件类型
        $this->assertStringContainsString('商业发票必须是 xlsx或xls 文件的合法 Base64 编码', $message);
        $responseData['commercialInvoiceFileBase64'] = '123123123';
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('POST', 'api/v3/inbound-orders', $responseData);
        $response->assertStatus(400);
        //字段 :attribute 不是合法的 Base64 编码
        $message = $response->json('message');
        $this->assertStringContainsString('商业发票必须是 xlsx或xls 文件的合法 Base64 编码', $message);
    }

    /**
     * test 验证 ERP 易仓 头程接口限制 请求返回 该接口未开放
     * @group v31
     */
    public function testStrategyECangRestrict()
    {
        //请求头程接口限制
        $responseData['erpName'] = 'ECang';
        //请求头程接口限制
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('GET', 'api/v3/inbound-orders', $responseData);
        $response->assertStatus(422);
        //该接口未开放提示信息
        $message = $response->json('message');
        $this->assertStringContainsString('该接口暂未开放', $message);

        //请求头程接口限制
        $responseData['erpName'] = 'ECang';
        //请求头程接口限制
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('DELETE', 'api/v3/inbound-orders/1', $responseData);
        $response->assertStatus(422);
        //该接口未开放提示信息
        $message = $response->json('message');
        $this->assertStringContainsString('该接口暂未开放', $message);

        //请求头程接口限制
        $responseData['erpName'] = 'ECang';
        //请求头程接口限制
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('PUT', 'api/v3/inbound-orders/1', $responseData);
        $response->assertStatus(422);
        //该接口未开放提示信息
        $message = $response->json('message');
        $this->assertStringContainsString('该接口暂未开放', $message);

        //请求头程接口限制
        $responseData['erpName'] = 'ECang';
        //请求头程接口限制
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('GET', 'api/v3/inbound-orders/1', $responseData);
        $response->assertStatus(422);
        //该接口未开放提示信息
        $message = $response->json('message');
        $this->assertStringContainsString('该接口暂未开放', $message);

        // 请求其他正常的接口 应该是可以使用的
        $responseData['erpName'] = 'ECang';
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('GET', 'api/v3/warehouses', $responseData);
        $response->assertStatus(200);
    }


    /**
     * 测试异步导入中的订单（表字段为导入中），测试我查询出库单列表
     * 预期：查不到这条记录被过滤了
     *
     * @group async-import-ing
     */
    public function testGetListAsyncImporting()
    {
        // 保证 redis 缓存是干净的
        Redis::del(InboundOrder::IMPORT_ING_ID_LIST_REDIS_KEY);
        $inboundOrder = factory(InboundOrder::class)->create(['warehouse_id' => 1, 'user_id' => 80000, 'is_official_shipper' => false, 'entry_type' => 'partly', 'trackingNumber' => 80000]);
        // 执行闭包函数获取实际的出库单对象
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('GET', '/api/v3/inbound-orders', [
            'erpName' => User::ERP_MABANG,
            'multiOrderIds' => $inboundOrder->orderId,
        ]);
        $response->assertStatus(200)
            ->assertJson([
                'data' => [
                    'total' => 1,
                ],
            ]);

        // 设置出库单的导入状态为导入中
        $inboundOrder->import_status = ExcelReader::$importStatusIng;
        $inboundOrder->save();

        // 查询入库单应该是不存在该条记录的
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('GET', '/api/v3/inbound-orders', [
            'erpName' => User::ERP_MABANG,
            'multiOrderIds' => $inboundOrder->orderId,
        ]);
        $response->assertStatus(200)
            ->assertJson([
                'data' => [
                    'total' => 0,
                ],
            ]);
    }

    /**
     * 测试异步导入中的订单（RedisKEY List 存在这个出库单 ID），测试我查询出库单列表
     * 预期：查不到这条记录被过滤了
     *
     * @group async-import-ing
     */
    public function testGetListAsyncImportingRedis()
    {
        // 创建一个入库单
        $inboundOrder = factory(InboundOrder::class)->create(['warehouse_id' => 1, 'user_id' => 80000, 'is_official_shipper' => false, 'entry_type' => 'partly', 'trackingNumber' => 80000]);
        // 这个时候查询是应该有这一条记录的
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('GET', '/api/v3/inbound-orders', [
            'erpName' => User::ERP_MABANG,
            'multiOrderIds' => $inboundOrder->orderId,
        ]);
        $response->assertStatus(200)
            ->assertJson([
                'data' => [
                    'total' => 1,
                ],
            ]);

        // 加上导入中 缓存的 ids 集合
        $redis = Redis::connection();
        $redis->lpush($inboundOrder::IMPORT_ING_ID_LIST_REDIS_KEY, $inboundOrder->id);

        // 获取列表应该不存在该条记录的
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('GET', '/api/v3/inbound-orders', [
            'erpName' => User::ERP_MABANG,
            'multiOrderIds' => $inboundOrder->orderId,
        ]);
        $response->assertStatus(200)
            ->assertJson([
                'data' => [
                    'total' => 0,
                ],
            ]);

        // 移除缓存 应该是 1
        $redis->lrem($inboundOrder::IMPORT_ING_ID_LIST_REDIS_KEY, 0, $inboundOrder->id);

        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('GET', '/api/v3/inbound-orders', [
            'erpName' => User::ERP_MABANG,
            'multiOrderIds' => $inboundOrder->orderId,
        ]);

        $response->assertStatus(200)
            ->assertJson([
                'data' => [
                    'total' => 1,
                ],
            ]);
    }
}
// @codingStandardsIgnoreEnd
