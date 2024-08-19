<?php

namespace Tests\Api\Temu;

use App\BulkCommodity;
use App\Commodity;
use App\Models\TemuSkuMap;
use App\Services\Temu\Tools\TemuTools;
use Carbon\Carbon;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\Queue;
use Tests\FeatureTestCase;

class BulkOrdersControllerTest extends FeatureTestCase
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
     * 测试创建带面单出库单成功
     */
    public function testCreateTemuQueryBulkBatchOrderSuccess()
    {
        $batchNo = $this->faker->numerify('test-batch-order-no-###');
        $commodity = factory(BulkCommodity::class)->create(
            ['user_id' => $this->userId]
        );
        $batchData = [
            "batchOrderNo" => $batchNo,
            "createOrderTs" => Carbon::now()->timestamp,
            "cwAccessToken" => $this->temuMap->cw_access_token,
            "cwCustomCode" => "10000",
            "cwProviderCode" => "XX",
            "cwProviderName" => "XXXX",
            "cwWarehouseCode" => "IL1",
            "cwWarehouseRegionCode" => "US",
            "interface_type" => "bg.certified.warehouse.order.createWithLabel",
            "logisticsProductList" => [],
            "orderList" => [
                [
                    "cwSkuCode" => "{$commodity->SKU}",
                    "orderSn" => "o00001",
                    "qty" => "2"
                ],
            ],
            "platform" => "Temu",
            "scene_id" => 57464976,
            "source_app_key" => "b6817d656d6cd7777cacc44fa",
            "carrier_name" => "UPS",
            "carrier_service" => "UPS Next Day Air",
            "tracking_number" => "xxxxxxx",
            "shipping_label" => "xxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx",
            "img_type" => "PDF"
        ];
        $batchData['sign'] = TemuTools::makeSign($batchData);

        $this->postJson(route('temu.warehouse.order.create.with.label'), $batchData)
            ->assertStatus(200)
            ->assertJsonFragment(['success' => true])
            ->assertSee($batchNo);
    }
}
