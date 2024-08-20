<?php

namespace Tests\Api\Temu;

use App\Models\TemuSkuMap;
use App\Services\Temu\Tools\TemuTools;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\Queue;
use Tests\FeatureTestCase;

class CommoditiesControllerTest extends FeatureTestCase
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
     * 测试商品查询成功（新）
     */
    public function testGetSkuInfoListSuccess()
    {
        $queryData = [
            "cwAccessToken" => $this->temuMap->cw_access_token,
        ];
        $queryData['sign'] = TemuTools::makeSign($queryData);
        $this->getJson(route('temu.sku-info-list', $queryData))
            ->assertStatus(200)
            ->assertJsonFragment(['success' => true])
            ->assertJsonFragment(['cwSkuCode' => (string)array_get($this->temuMap->skus, 0)]);
    }
    /**
     * @group Temu
     * 测试库存查询成功(旧)
     */
    public function testGetCommodityListSuccess()
    {
        $sku =  (string)array_get($this->temuMap->skus, 0);
        $queryData = [
            "cwSkuCodeList" => [$sku],
            "cwAccessToken" => $this->temuMap->cw_access_token,
        ];
        $queryData['sign'] = TemuTools::makeSign($queryData);
        $this->json('GET', route('temu.commodities.commodity-list'), $queryData)
            ->assertStatus(200)
            ->assertJsonFragment(['success' => true])
            ->assertJsonFragment(['cwSkuCode' => $sku]);
    }
}
