<?php

namespace Tests\Api\Temu;

use App\Commodity;
use App\Models\Temu\TemuQueryReturnOrder;
use App\Models\TemuSkuMap;
use App\ReturnOrder;
use App\Services\Temu\Tools\TemuTools;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\Queue;
use Tests\FeatureTestCase;

class ReturnOrdersControllerTest extends FeatureTestCase
{
//    use WithFaker;
//
//    private $userId;
//    private $temuMap;

//    public function setUp(): void
//    {
//        parent::setUp();
//        $this->mockUserPanel([]);
//        $this->seed(TestingSeeder::class);
//        $temuMap = factory(TemuSkuMap::class)->create();
//        $temuMap->cw_access_token = TemuTools::makeToken($temuMap->user_id);
//        $temuMap->save();
//        $this->temuMap = $temuMap;
//        $this->userId = $temuMap->user_id;
//    }
//
//    /**
//     * @group Temu
//     * 测试创建入库单成功
//     */
//    public function testCreateTemuQueryReturnSuccess()
//    {
//        Queue::fake();
//        $commodity = factory(Commodity::class)->create(
//            ['user_id' => $this->userId]
//        );
//        $commodity2 = factory(Commodity::class)->create(
//            ['user_id' => $this->userId]
//        );
//        $returnNo = $this->faker->numerify('CPR-###-###-#####');
//        $returnData = [
//            "cwProviderCode" => "TEST_CODE",
//            "cwProviderName" => "测试服务商",
//            "cwCustomCode" =>  $this->temuMap->cw_custom_code,
//            "cwAppKey" => null,
//            "cwAccessToken" => $this->temuMap->cw_access_token,
//            "platform" => "Temu",
//            "returnOrderNo" => $returnNo,
//            "cwWarehouseCode" => null,
//            "logisticsProviderName" => "USPS",
//            "waybillSn" => "TEST_" . $returnNo,
//            "auxiliaryWaybillSnList" => null,
//            "recipientAddress" => [
//                "addressLine1" => "line1dsdss",
//                "addressLine2" => "line2sdds",
//                "email" => "test111@google.com",
//                "mobile" => "1234567890",
//                "name" => "simondd",
//                "postCode" => "99501",
//                "region1ShortName" => "US",
//                "region2Name" => "Alaska",
//                "region3Name" => "Anchorage"
//            ],
//            "returnGoodsList" => [
//                [
//                    "batchOrderNo"  => "test-bacth-order-no-001",
//                    "handleMethod" =>  "NS",
//                    "productCode" => $commodity->SKU,
//                    "productNum" => 1
//                ],
//                [
//                    "batchOrderNo"  => "test-bacth-order-no-002",
//                    "handleMethod" =>  "NS",
//                    "productCode" => $commodity2->SKU,
//                    "productNum" => 2
//                ]
//            ]
//        ];
//        $returnData['sign'] = TemuTools::makeSign($returnData);
//
//        $this->postJson(route('temu.return-orders.create'), $returnData)
//        ->assertStatus(200)
//        ->assertJsonFragment(['success' => true])
//        ->assertSee($returnNo);
//        //  断言已创建抽象层数据
//        $this->assertNotNull(TemuQueryReturnOrder::where('return_order_no', $returnNo)->first());
//    }
//    /**
//     * @group Temu
//     * 测试更新入库单成功
//     */
//    public function testUpdateTemuQueryReturnSuccess()
//    {
//        Queue::fake();
//        $commodity = factory(Commodity::class)->create(
//            ['user_id' => $this->userId]
//        );
//        $commodity2 = factory(Commodity::class)->create(
//            ['user_id' => $this->userId]
//        );
//        $temuReturn = factory(TemuQueryReturnOrder::class)->create([
//            'user_id' => $this->userId
//        ]);
//        $temuReturn->state = TemuQueryReturnOrder::STATE_ACCEPTED;
//        $returnOrder = factory(ReturnOrder::class)->create([
//            'user_id' => $this->userId,
//        ]);
//        $temuReturn->return_orderable_type = get_class($returnOrder);
//        $temuReturn->return_orderable_id = $returnOrder->id;
//        $temuReturn->recipient_address = [
//            "addressLine1" => "line1dsdss",
//            "addressLine2" => "line2sdds",
//            "email" => "test111@google.com",
//            "mobile" => "1234567890",
//            "name" => "simondd",
//            "postCode" => "99501",
//            "region1ShortName" => "US",
//            "region2Name" => "Alaska",
//            "region3Name" => "Anchorage"
//        ];
//        $temuReturn->save();
//        $returnData = [
//            "cwProviderCode" => "TEST_CODE",
//            "cwProviderName" => "测试服务商",
//            "cwCustomCode" =>  $this->temuMap->cw_custom_code,
//            "cwAppKey" => null,
//            "cwAccessToken" => $this->temuMap->cw_access_token,
//            "platform" => "Temu",
//            "returnOrderNo" => $temuReturn->return_order_no,
//            "cwWarehouseCode" => null,
//            "waybillSn" => "TEST_" . $temuReturn->return_order_no,
//            "auxiliaryWaybillSnList" => null,
//            "returnGoodsList" => [
//                [
//                    "batchOrderNo"  => "test-bacth-order-no-001",
//                    "handleMethod" =>  "NS",
//                    "productCode" => $commodity->SKU,
//                    "productNum" => 1
//                ],
//                [
//                    "batchOrderNo"  => "test-bacth-order-no-002",
//                    "handleMethod" =>  "NS",
//                    "productCode" => $commodity2->SKU,
//                    "productNum" => 2
//                ]
//            ]
//        ];
//        $returnData['sign'] = TemuTools::makeSign($returnData);
//
//        $this->postJson(route('temu.return-orders.update'), $returnData)
//        ->assertStatus(200)
//        ->assertJsonFragment(['success' => true])
//        ->assertSee($temuReturn->return_order_no);
//        // 重新创建逻辑层数据
//        $this->assertNotNull($newOrder = TemuQueryReturnOrder::where('return_order_no', $temuReturn->return_order_no)->first());
//        $this->assertEquals($returnData['returnGoodsList'], $newOrder->return_goods_list);
//    }
//    /**
//     * @group Temu
//     * 测试重复创建入库单成功
//     */
//    public function testReCreateTemuQueryReturnSuccess()
//    {
//        $returnOrder = factory(TemuQueryReturnOrder::class)->create([
//            'user_id' => $this->userId
//        ]);
//        $returnData = [
//            "cwProviderCode" => "TEST_CODE",
//            "cwProviderName" => "测试服务商",
//            "cwCustomCode" =>  $this->temuMap->cw_custom_code,
//            "cwAppKey" => null,
//            "cwAccessToken" => $this->temuMap->cw_access_token,
//            "platform" => "Temu",
//            "returnOrderNo" => $returnOrder->return_order_no,
//            "cwWarehouseCode" => null,
//            "logisticsProviderName" => "USPS",
//            "waybillSn" => "TEST_" . $returnOrder->return_order_no,
//            "auxiliaryWaybillSnList" => null,
//            "recipientAddress" => [
//                "addressLine1" => "line1dsdss",
//                "addressLine2" => "line2sdds",
//                "email" => "test111@google.com",
//                "mobile" => "1234567890",
//                "name" => "simondd",
//                "postCode" => "99501",
//                "region1ShortName" => "US",
//                "region2Name" => "Alaska",
//                "region3Name" => "Anchorage"
//            ],
//            "returnGoodsList" => []
//        ];
//        $returnData['sign'] = TemuTools::makeSign($returnData);
//
//        $this->postJson(route('temu.return-orders.create'), $returnData)
//            ->assertStatus(200)
//            ->assertJsonFragment(['success' => true])
//            ->assertSee($returnOrder->return_order_no)
//            ->assertSee($returnOrder->status);
//
//        // 断言未重复创建逻辑层
//        $this->assertEquals(1, TemuQueryReturnOrder::count());
//    }
//    /**
//     * @group Temu
//     * 测试重复创建入库单失败 -参数错误
//     */
//    public function testReCreateTemuQueryReturnFail()
//    {
//        $returnNo = $this->faker->numerify('CPR-###-###-#####');
//        $returnData = [
//            "cwProviderCode" => "TEST_CODE",
//            "cwProviderName" => "测试服务商",
//            "cwCustomCode" =>  $this->temuMap->cw_custom_code,
//            "cwAppKey" => null,
//            "cwAccessToken" => $this->temuMap->cw_access_token,
//            "platform" => "Temu",
//            "returnOrderNo" => $returnNo,
//            "cwWarehouseCode" => null,
//            "logisticsProviderName" => "USPS",
//            "waybillSn" => "TEST_" . $returnNo,
//            "auxiliaryWaybillSnList" => null,
//            "recipientAddress" => [
//                "addressLine1" => "line1dsdss",
//                "addressLine2" => "line2sdds",
//                "email" => "test111@google.com",
//                "mobile" => "1234567890",
//                "name" => "simondd",
//                "postCode" => "99501",
//                "region1ShortName" => "US",
//                "region2Name" => "Alaska",
//                "region3Name" => "Anchorage"
//            ],
//            "returnGoodsList" => []
//        ];
//        $returnData['sign'] = TemuTools::makeSign($returnData);
//
//        $this->postJson(route('temu.return-orders.create'), $returnData)
//            ->assertStatus(200)
//            ->assertJsonFragment(['success' => false]);
//    }
//    /**
//     * @group Temu
//     * 测试入库单取消成功
//     */
//    public function testCancelTemuQueryReturnSuccess()
//    {
//        $temuReturn = factory(TemuQueryReturnOrder::class)->create([
//            'user_id' => $this->userId
//        ]);
//        // 关联系统退仓
//        $returnOrder = factory(ReturnOrder::class)->create([
//            'user_id' => $this->userId,
//        ]);
//        $temuReturn->return_orderable_type = get_class($returnOrder);
//        $temuReturn->return_orderable_id = $returnOrder->id;
//        $temuReturn->save();
//
//        $returnData = [
//            "returnOrderNo" => $temuReturn->return_order_no,
//            "cwAccessToken" => $this->temuMap->cw_access_token,
//        ];
//        $returnData['sign'] = TemuTools::makeSign($returnData);
//
//        $this->postJson(route('temu.return-orders.cancel'), $returnData)
//            ->assertStatus(200)
//            ->assertJsonFragment(['success' => true])
//            ->assertSee($temuReturn->return_order_no);
//    }
}
