<?php

namespace Tests\Api\Temu;

use App\Commodity;
use App\Models\Temu\TemuQueryBatchOrder;
use App\Models\Temu\TemuQueryBatchOrderList;
use App\Models\TemuSkuMap;
use App\OrderAddress;
use App\OrderItem;
use App\OutboundOrder;
use App\Services\Temu\Tools\TemuTools;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\FeatureTestCase;

class OrderTrackingControllerTest extends FeatureTestCase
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
     * 测试获取物流轨迹失败 - 追踪号不存在
     */
    public function testGetOrderTrackingFail()
    {
        $queryData = [
            "cwAccessToken" => $this->temuMap->cw_access_token,
            "trackingNo" => $this->faker->word(),
            'platform' => 'Temu',
            'cwProviderCode' => $this->faker->word(),
            'cwProviderName' => $this->faker->word(),
            "cwCustomCode" =>  $this->temuMap->cw_custom_code,
            'cwAppKey' => $this->faker->word(),
            'interface_type' => $this->faker->word(),
            'source_app_key' => $this->faker->word(),
            'target_app_key' => $this->faker->word(),
            'scene_id' => $this->faker->word(),
        ];
        $queryData['sign'] = TemuTools::makeSign($queryData);
        $this->postJson(route('temu.order-tracking'), $queryData)
            ->assertStatus(200)
            ->assertJsonFragment(['success' => false]);
    }
}
