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
        $responseData['trackingNumber'] = $this->faker->randomNumber(8);
        //随机生产remark
        $responseData['remark'] = 'test';
        //随机生产箱子数据
        $responseData['boxes'] = [
            [
                'boxId' => 1,
                'items' => [
                    [
                        'id'    => $commodity->id,
                        'count' => 33
                    ],
                    [
                        'id'    => $commodity2->id,
                        'count' => 33
                    ]
                ]
            ],
            [
                'boxId' => 2,
                'items' => [
                    [
                        'id'    => $commodity->id,
                        'count' => 33
                    ],
                    [
                        'id'    => $commodity2->id,
                        'count' => 33
                    ]
                ]
            ]
        ];
        //生成一个xlsx的base64文件
        $responseData['commercialInvoiceFile'] =
            base64_encode(file_get_contents(base_path('tests/files/import_outbound_orders.xlsx')));
        $responseData['packingListFile'] =
            base64_encode(file_get_contents(base_path('tests/files/import_outbound_orders.xlsx')));
        $responseData['customsFile'] =
            base64_encode(file_get_contents(base_path('tests/files/import_outbound_orders.xlsx')));
        $responseData['erpName'] = User::ERP_MABANG;
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('POST', 'api/v3/inbound-orders', $responseData);
        $response->assertStatus(200);
        $info = InboundOrder::query()->where('trackingNumber', $responseData['trackingNumber'])->first();
        $this->assertNotNull($info);
        $this->assertEquals($info->trackingNumber, $responseData['trackingNumber']);
        $this->assertEquals($info->remark, $responseData['remark']);
        $this->assertEquals($info->entry_type, $responseData['entryType']);

        //更新入库单
        $responseData['trackingNumber'] = $this->faker->randomNumber(8);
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

        //上传错误类型的文件
        $responseData['commercialInvoiceFile'] =
            base64_encode(file_get_contents(base_path('tests/files/ChargeManager/BulkOutboundOrder.csv')));
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('POST', 'api/v3/inbound-orders', $responseData);
        $response->assertStatus(422);
        //\u4e0d\u652f\u6301\u7684\u6587\u4ef6\u7c7b\u578b
        $message = $response->json('message');
        $this->assertStringContainsString('不支持的文件类型', $message);

        //不传trackingNumber
        $responseData['trackingNumber'] = '';
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('POST', 'api/v3/inbound-orders', $responseData);
        $response->assertStatus(400);
        //不传erpName
        $responseData['trackingNumber'] = $this->faker->randomNumber(8);
        $responseData['erpName'] = '';
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('POST', 'api/v3/inbound-orders', $responseData);
        $response->assertStatus(400);
        //不传boxes
        $responseData['erpName'] = User::ERP_MABANG;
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
        ])->json('GET', 'api/v3/inbound-orders/1', ['erpName' => User::ERP_MABANG]);
        $response->assertStatus(422);
        $message = $response->json('message');
        $this->assertStringContainsString('入库单不存在', $message);
        //创建一个入库单
        $inboundOrder = factory(InboundOrder::class)->create(['trackingNumber' => 80000]);
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('GET', 'api/v3/inbound-orders/' . $inboundOrder->entryId, ['erpName' => User::ERP_MABANG]);
        $response->assertStatus(200);
        $data = $response->json('data');
        $this->assertEquals($data['trackingNumber'], $inboundOrder->trackingNumber);
        //不存在的erpName
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('GET', 'api/v3/inbound-orders/' . $inboundOrder->entryId, ['erpName' => '']);
        $response->assertStatus(400);
        //不传
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('GET', 'api/v3/inbound-orders/' . $inboundOrder->entryId, []);
        $response->assertStatus(400);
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
        $inboundOrder = factory(InboundOrder::class)->create(['user_id' => 80000]);
        $inboundOrder2 = factory(InboundOrder::class)->create(['user_id' => 80000]);
        $inboundOrder3 = factory(InboundOrder::class)->create(['user_id' => 80000]);
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('GET', 'api/v3/inbound-orders', [
            'erpName'  => User::ERP_MABANG,
            'entryIds' => "$inboundOrder->entryId,$inboundOrder2->entryId,$inboundOrder3->entryId"
        ]);
        $response->assertStatus(200);
        $data = $response->json('data.data');
        $this->assertEquals(count($data), 3);
        //超过50个entryIds
        $entryIds = '';
        for ($i = 0; $i < 51; $i++) {
            $entryIds .= $i . ',';
        }
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('GET', 'api/v3/inbound-orders', [
            'erpName'  => User::ERP_MABANG,
            'entryIds' => $entryIds
        ]);
        $response->assertStatus(422);
        //入库单ID不能超过50个 断言
        $message = $response->json('message');
        $this->assertStringContainsString('入库单ID不能超过50个', $message);
        //不传erpName
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('GET', 'api/v3/inbound-orders', [
            'entryIds' => "$inboundOrder->entryId,$inboundOrder2->entryId,$inboundOrder3->entryId"
        ]);
        $response->assertStatus(400);
        //不传entryIds
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('GET', 'api/v3/inbound-orders', [
            'erpName' => User::ERP_MABANG
        ]);
        $response->assertStatus(200);
        $data = $response->json('data.data');
        $this->assertEquals(count($data), 3);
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
        ])->json('DELETE', 'api/v3/inbound-orders/' . $inboundOrder->entryId, ['erpName' => User::ERP_MABANG]);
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
        ])->json('DELETE', 'api/v3/inbound-orders/1', ['erpName' => User::ERP_MABANG]);
        $response->assertStatus(422);
        $message = $response->json('message');
        $this->assertStringContainsString('入库单不存在', $message);
    }
}
