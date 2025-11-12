<?php

namespace Tests\old\Api\Temu;

use App\Models\TemuSkuMap;
use App\Models\WarehouseShippingChannel;
use App\Services\Business\ThirdpartyLogicServices\Service\Temu\Tools\TemuTools;
use App\Warehouse;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\old\FeatureTestCase;

class ShippingChannelsControllerTest extends FeatureTestCase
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
     * 测试仓库物流信息查询成功
     */
    public function testGetWarehousesListSuccess()
    {
        $warehouse = Warehouse::find(1);
        // TEMU 支持的渠道
        $channelKey = 'UPS_GRD';
        // TEMU 不支持的渠道
        $unSupportChannelKey = 'PAC_SS';
        factory(WarehouseShippingChannel::class)->create(['warehouse_id' => $warehouse->id, 'channel_key' => $channelKey]);
        factory(WarehouseShippingChannel::class)->create(['warehouse_id' => $warehouse->id, 'channel_key' => $unSupportChannelKey]);
        $queryData = [
            "cwAccessToken" => $this->temuMap->cw_access_token,
            'cwWarehouseCode' => $warehouse->code,
            'platform' => 'Temu',
            'cwProviderCode' => $this->faker->word(),
            'cwProviderName' => $this->faker->word(),
            "cwCustomCode" =>  $this->temuMap->cw_custom_code,
            'interface_type' => $this->faker->word(),
            'source_app_key' => $this->faker->word(),
            'target_app_key' => $this->faker->word(),
            'scene_id' => $this->faker->word(),
        ];
        $queryData['sign'] = TemuTools::makeSign($queryData);
        $this->postJson(route('temu.logistics.product.list.batch.get'), $queryData)
            ->assertStatus(200)
            ->assertJsonFragment(['logisticsProductCode' => $channelKey])
            ->assertJsonFragment(['cwWarehouseCode' => $warehouse->code])
            ->assertJsonFragment(['success' => true])
            ->assertDontSee($unSupportChannelKey);
    }
}
