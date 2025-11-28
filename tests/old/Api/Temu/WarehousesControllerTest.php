<?php

namespace Tests\old\Api\Temu;

use App\Models\TemuSkuMap;
use App\Services\Business\ThirdpartyLogicServices\Service\Temu\Tools\TemuTools;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\old\FeatureTestCase;

class WarehousesControllerTest extends FeatureTestCase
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
     * 测试仓库信息查询成功
     */
    public function testGetWarehousesListSuccess()
    {
        $queryData = [
            "cwAccessToken" => $this->temuMap->cw_access_token,
        ];
        $queryData['sign'] = TemuTools::makeSign($queryData);
        $this->postJson(route('temu.warehouses.warehouse-list'), $queryData)
            ->assertStatus(200)
            ->assertJsonFragment(['success' => true]);
    }
}
