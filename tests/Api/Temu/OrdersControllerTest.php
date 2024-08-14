<?php

namespace Tests\Api\Temu;

use App\Commodity;
use App\Models\WarehouseBindChannel;
use App\Warehouse;
use Carbon\Carbon;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\Queue;
use Tests\FeatureTestCase;

class OrdersControllerTest extends FeatureTestCase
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
     * 测试创建出库单成功
     */
    public function testCreateTemuQueryBatchOrderSuccess()
    {
        $batchNo = $this->faker->numerify('test-batch-order-no-###');
        $commodity = factory(Commodity::class)->create([
            'width' => 10,
            'length' => 10,
            'height' => 10,
            'weight' => 10,
            'user_id' => $this->userId
        ]);
        $channelKey = 'PAC_SS';
        $warehouse = Warehouse::first();
        factory(WarehouseBindChannel::class)->create(['warehouse_id' => $warehouse->id, 'channel_key' => $channelKey]);

        $batchData = [
            "batchOrderNo" => $batchNo,
             "consignee" => [
                "addressLine1" => "address1 Postfiliale 560",
                "addressLine2" => "",
                "cityName" => "Mayo",
                "email" => "1receivertest@w.com.cn",
                "houseNo" => "12345",
                "mobile" => "1234567890",
                "postCode" => "32066",
                "receiptName" => "apitestlong001",
                "regionCode" => "US",
                "stateName" => "FL"
            ],
            "createOrderTs" => Carbon::now()->timestamp,
            "cwAccessToken" => "tPNRJN8bjYXGV9nrGtjnh",
            "cwCustomCode" => "10000",
            "cwProviderCode" => "XX",
            "cwProviderName" => "XXXX",
            "cwWarehouseCode" => $warehouse->code,
            "cwWarehouseRegionCode" => "US",
            "interface_type" => "bg.certified.warehouse.order.create",
            "logisticsProductList" => [$channelKey],
            "orderList" => [
                [
                    "cwSkuCode" => $commodity->SKU,
                    "orderSn" => "o00001",
                    "qty" => 2
                ],
                [
                    "cwSkuCode" => $commodity->SKU,
                    "orderSn" => "o00002",
                    "qty" => 2
                ],
                [
                    "cwSkuCode" => $commodity->SKU,
                    "orderSn" => "o00002",
                    "qty" => 2
                ],
            ],
            "platform" => "Temu",
            "scene_id" => 57464976,
            "sign" => "D7E2C47B94E7329150743A372AD",
            "source_app_key" => "b6817d656d6cd7777cacc44fa",
            "target_app_key" => "b9ba9f42d42a7263d26152a96f"
        ];

        $this->postJson(route('temu.warehouse.order.create'), $batchData)
            ->assertStatus(200)
            ->assertJsonFragment(['success' => true])
            ->assertSee($batchNo);
    }
}
