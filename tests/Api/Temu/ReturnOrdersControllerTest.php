<?php

namespace Tests\Api\Temu;

use App\Commodity;
use App\Models\Temu\TemuQueryReturnOrder;
use App\Models\TemuSkuMap;
use App\Services\Temu\Tools\TemuTools;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\Queue;
use Tests\FeatureTestCase;

class ReturnOrdersControllerTest extends FeatureTestCase
{
    use WithFaker;

    private $userId;
    private $temuMap;

    public function setUp(): void
    {
        parent::setUp();
        $this->mockUserPanel([]);
        $this->seed(TestingSeeder::class);
        $temuMap = factory(TemuSkuMap::class)->create();
        $temuMap->cw_access_token = TemuTools::makeToken($temuMap->user_id);
        $temuMap->save();
        $this->temuMap = $temuMap;
        $this->userId = $temuMap->user_id;
    }

    /**
     * @group Temu
     * 测试创建入库单成功
     */
    public function testCreateTemuQueryReturnSuccess()
    {
        Queue::fake();
        $commodity = factory(Commodity::class)->create(
            ['user_id' => $this->userId]
        );
        $commodity2 = factory(Commodity::class)->create(
            ['user_id' => $this->userId]
        );
        $returnNo = $this->faker->numerify('CPR-###-###-#####');
        $returnData = [
            "cwProviderCode" => "TEST_CODE",
            "cwProviderName" => "测试服务商",
            "cwCustomCode" => "100001",
            "cwAppKey" => null,
            "cwAccessToken" => $this->temuMap->cw_access_token,
            "platform" => "Temu",
            "returnOrderNo" => $returnNo,
            "cwWarehouseCode" => null,
            "logisticsProviderName" => "USPS",
            "waybillSn" => "TEST_" . $returnNo,
            "auxiliaryWaybillSnList" => null,
            "recipientAddress" => [
                "addressLine1" => "line1dsdss",
                "addressLine2" => "line2sdds",
                "email" => "test111@google.com",
                "mobile" => "1234567890",
                "name" => "simondd",
                "postCode" => "99501",
                "region1ShortName" => "US",
                "region2Name" => "Alaska",
                "region3Name" => "Anchorage"
            ],
            "returnGoodsList" => [
                [
                    "batchOrderNo"  => "test-bacth-order-no-001",
                    "handleMethod" =>  "NS",
                    "productCode" => $commodity->SKU,
                    "productNum" => 1
                ],
                [
                    "batchOrderNo"  => "test-bacth-order-no-002",
                    "handleMethod" =>  "NS",
                    "productCode" => $commodity2->SKU,
                    "productNum" => 2
                ]
            ]
        ];
        $returnData['sign'] = TemuTools::makeSign($returnData);

        $this->postJson(route('temu.return-orders.create'), $returnData)
        ->assertStatus(200)
        ->assertJsonFragment(['success' => true])
        ->assertSee($returnNo);
        //  断言已创建抽象层数据
        $this->assertNotNull(TemuQueryReturnOrder::where('return_order_no', $returnNo)->first());
    }
}
