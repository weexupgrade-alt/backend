<?php

namespace Tests\old\Api\Temu;

use App\Commodity;
use App\Jobs\Temu\DeliveryFeeCalcPush;
use App\Models\Temu\TemuQueryDeliveryFeeCalc;
use App\Models\TemuSkuMap;
use App\Models\WarehouseShippingChannel;
use App\Services\Business\ThirdpartyLogicServices\Service\Temu\Tools\TemuTools;
use App\Warehouse;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\Queue;
use Tests\old\FeatureTestCase;

class DeliveryFeeControllerTest extends FeatureTestCase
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
     * 测试创建运费查询成功
     */
    public function testCreateTemuQueryDeliveryFeeCalcSuccess()
    {
        Queue::fake();
        $commodity = factory(Commodity::class)->create([
            'length' => 10,
            'width' => 10,
            'height' => 10,
            'weight' => 10,
            'user_id' => $this->userId
        ]);
        $channelKey = 'FedEx_GRD';
        $warehouse = Warehouse::find(1);
        factory(WarehouseShippingChannel::class)->create(['warehouse_id' => $warehouse->id, 'channel_key' => $channelKey]);

        $queryData = [
            "batchGroupId" => "CWBA01240604740177387283820544",
            "batchOrderInfoList" => [
                [
                    "batchId" => "CWTB01240604740177647103836160",
                    "cwWarehouseCode" => $warehouse->code,
                    "logisticsProductCode" => $channelKey,
                    "orderList" => [
                        [
                            "cwSkuCode" => "{$commodity->SKU}",
                            "qty" => "1",
                        ],
                    ],
                ],
            ],
            "cityName" => "CLARKSVILLE",
            "cwAccessToken" => $this->temuMap->cw_access_token,
            "cwCustomCode" =>  $this->temuMap->cw_custom_code,
            "cwProviderCode" => "XXX",
            "cwProviderName" => "XX",
            "interface_type" => "bg.certified.warehouse.delivery.fee.calc",
            "platform" => "Temu",
            "postCode" => "37042",
            "regionCode" => "US",
            "scene_id" => "3336651",
            "source_app_key" => "bd4ccf66c61b69806e0ebe1e5",
            "stateName" => "TN",
            "target_app_key" => "eca41e5c0ed14509f453dae95d",
        ];
        $queryData['sign'] = TemuTools::makeSign($queryData);

        $this->postJson(route('temu.delivery-fee-calc'), $queryData)
            ->assertStatus(200)
            ->assertJsonFragment(['success' => true]);

        // 推送计算数据
        Queue::assertPushedOn('temu:delivery-fee-calc', DeliveryFeeCalcPush::class);
        //  断言已创建抽象层数据
        $this->assertNotNull(TemuQueryDeliveryFeeCalc::where('batch_group_id', $queryData['batchGroupId'])->first());
    }
}
