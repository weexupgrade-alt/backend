<?php

namespace Tests\Api\V3;

use App\Commodity;
use App\InboundOrder;
use App\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\FeatureTestCase;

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
            base64_encode(file_get_contents(base_path('tests/files/import_outbound_orders.xlsx')));
        $responseData['customsFileBase64'] =
            base64_encode(file_get_contents(base_path('tests/files/import_outbound_orders.xlsx')));
        $responseData['packingListFileBase64'] =
            base64_encode(file_get_contents(base_path('tests/files/import_outbound_orders.xlsx')));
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
            base64_encode(file_get_contents(base_path('tests/files/ChargeManager/BulkOutboundOrder.csv')));
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('POST', 'api/v3/inbound-orders', $responseData);
        $response->assertStatus(422);
        //\u4e0d\u652f\u6301\u7684\u6587\u4ef6\u7c7b\u578b
        $message = $response->json('message');
        $this->assertStringContainsString('不支持的文件类型', $message);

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
        $this->assertStringContainsString('不支持的ERP, 请联系客服', $resMessage);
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
            base64_encode(file_get_contents(base_path('tests/files/import_outbound_orders.xlsx')));
        $responseData['customsFileBase64'] =
            base64_encode(file_get_contents(base_path('tests/files/import_outbound_orders.xlsx')));
        $responseData['packingListFileBase64'] =
            base64_encode(file_get_contents(base_path('tests/files/import_outbound_orders.xlsx')));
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
            base64_encode(file_get_contents(base_path('tests/files/ChargeManager/BulkOutboundOrder.csv')));
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('POST', 'api/v3/inbound-orders', $responseData);
        $response->assertStatus(422);
        //\u4e0d\u652f\u6301\u7684\u6587\u4ef6\u7c7b\u578b
        $message = $response->json('message');
        $this->assertStringContainsString('不支持的文件类型', $message);
        $responseData['commercialInvoiceFileBase64'] =
            base64_encode(file_get_contents(base_path('tests/files/import_outbound_orders.xlsx')));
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
        $this->assertStringContainsString('不支持的ERP, 请联系客服', $resMessage);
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
        //不支持的ERP, 请联系客服
        $response->assertStatus(400);
        $message = $response->json('message');
        $this->assertStringContainsString('不支持的ERP, 请联系客服', $message);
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
        $this->assertEquals('不支持的ERP, 请联系客服', $responseData['message']);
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
}
