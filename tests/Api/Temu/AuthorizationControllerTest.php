<?php

namespace Tests\Api\Temu;

use App\Models\TemuSkuMap;
use App\Models\WarehouseShippingChannel;
use App\Services\Temu\Tools\TemuTools;
use App\Warehouse;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\Queue;
use Tests\FeatureTestCase;

class AuthorizationControllerTest extends FeatureTestCase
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
     * 测试TOKEN验证成功
     */
    public function testTokenVerifySuccess()
    {
        $queryData = [
            "cwAccessToken" => $this->temuMap->cw_access_token,
            'interface_type' => $this->faker->word(),
            'source_app_key' => $this->faker->word(),
            'target_app_key' => $this->faker->word(),
            'scene_id' => $this->faker->word(),
            'sign' => $this->faker->word(),
        ];
        $queryData['sign'] = TemuTools::makeSign($queryData);
        $this->postJson(route('warehouse-token-verify'), $queryData)
            ->assertStatus(200)
            ->assertJsonFragment(['success' => true]);
    }
}
