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

class DeliveryFeeControllerTest extends FeatureTestCase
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
     * 测试创建运费查询成功
     */
    public function testCreateTemuQueryDeliveryFeeCalcSuccess()
    {
        $commodity = factory(Commodity::class)->create([
            'length' => 10,
            'width' => 10,
            'height' => 10,
            'weight' => 10,
            'user_id' => $this->userId
        ]);
        $channelKey = 'FedEx_GRD';
        $warehouse = Warehouse::first();
        factory(WarehouseBindChannel::class)->create(['warehouse_id' => $warehouse->id, 'channel_key' => $channelKey]);

        $queryData = [
            "batchGroupId" => "CWBA01240604740177387283820544",
            "batchOrderInfoList" => [
                [
                    "batchId" => "CWTB01240604740177647103836160",
                    "cwWarehouseCode" => $warehouse->code,
                    "logisticsProductCode" => $channelKey,
                    "orderList" => [
                        [
                            "cwSkuCode" => $commodity->SKU,
                            "qty" => 1,
                        ],
                    ],
                ],
            ],
            "cityName" => "CLARKSVILLE",
            "cwAccessToken" => "FNSI6nAcEIOJiqzAuLrYnv",
            "cwCustomCode" => "sdfsd",
            "cwProviderCode" => "XXX",
            "cwProviderName" => "XX",
            "interface_type" => "bg.certified.warehouse.delivery.fee.calc",
            "platform" => "Temu",
            "postCode" => "37042",
            "regionCode" => "US",
            "scene_id" => 3336651,
            "sign" => "B4312ABE5B50EC01E64F93F54553",
            "source_app_key" => "bd4ccf66c61b69806e0ebe1e5",
            "stateName" => "TN",
            "target_app_key" => "eca41e5c0ed14509f453dae95d",
        ];


        $this->getJson(route('temu.delivery-fee-calc', $queryData))
            ->assertStatus(200)
            ->assertJsonFragment(['success' => true]);
    }
}
