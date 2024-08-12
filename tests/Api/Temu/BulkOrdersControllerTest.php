<?php

namespace Tests\Api\Temu;

use App\BulkCommodity;
use App\Commodity;
use Carbon\Carbon;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\Queue;
use Tests\FeatureTestCase;

class BulkOrdersControllerTest extends FeatureTestCase
{
    use WithFaker;

    private $userId;

    public function setUp(): void
    {
        parent::setUp();
        $this->mockUserPanel([]);
        $this->seed(TestingSeeder::class);
        $this->userId = 80000;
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
            "cwAccessToken" => "tPNRJN8bjYXGV9nrGtjnh",
            "cwCustomCode" => "10000",
            "cwProviderCode" => "XX",
            "cwProviderName" => "XXXX",
            "cwWarehouseCode" => "IL1",
            "cwWarehouseRegionCode" => "US",
            "interface_type" => " bg.certified.warehouse.order.createWithLabel ",
            "logisticsProductList" => [],
            "orderList" => [
                [
                    "cwSkuCode" => $commodity->SKU,
                    "orderSn" => "o00001",
                    "qty" => 2
                ],
            ],
            "platform" => "Temu",
            "scene_id" => 57464976,
            "sign" => "D7E2C47B94E7329150743A372AD",
            "source_app_key" => "b6817d656d6cd7777cacc44fa",
            "carrier_name" => "UPS",
            "carrier_service" => "UPS Next Day Air",
            "tracking_number" => "xxxxxxx",
            "shipping_label" => "xxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx",
            "img_type" => "PDF"
        ];

        $this->postJson(route('temu.warehouse.order.create.with.label'), $batchData)
            ->assertStatus(200)
            ->assertJsonFragment(['success' => true])
            ->assertSee($batchNo);
    }
}
