<?php

namespace Tests\old\Api\Temu;

use App\Commodity;
use App\Models\TemuSkuMap;
use App\Services\Business\ThirdpartyLogicServices\Service\Temu\Tools\TemuTools;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\old\FeatureTestCase;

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
            'cwProviderCode' => $this->faker->word(),
            'cwProviderName' => $this->faker->word(),
            "cwCustomCode" =>  $this->temuMap->cw_custom_code,
            'platform' => 'Temu',
            'interface_type' => $this->faker->word(),
            'source_app_key' => $this->faker->word(),
            'target_app_key' => $this->faker->word(),
            'scene_id' => $this->faker->word(),
        ];
        $queryData['sign'] = TemuTools::makeSign($queryData);
        $this->postJson(route('temu.sku-info-list'), $queryData)
            ->assertStatus(200)
            ->assertJsonFragment(['success' => true])
            ->assertJsonFragment(['cwSkuCode' => (string)array_get($this->temuMap->skus, 0)]);
    }
    /**
     * @group Temu
     * 测试商品查询成功（新）
     */
    public function testGetSkuInfoListWithSkuSuccess()
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->userId,
        ]);
        $skus = $this->temuMap->skus;
        $skus[] = $commodity->SKU;
        $this->temuMap->skus = $skus;
        $this->temuMap->save();
        $skuString = (string)$commodity->SKU;
        $queryData = [
            "cwSkuCodeList" => [$skuString],
            "cwAccessToken" => $this->temuMap->cw_access_token,
            'cwProviderCode' => $this->faker->word(),
            'cwProviderName' => $this->faker->word(),
            "cwCustomCode" =>  $this->temuMap->cw_custom_code,
            'platform' => 'Temu',
            'interface_type' => $this->faker->word(),
            'source_app_key' => $this->faker->word(),
            'target_app_key' => $this->faker->word(),
            'scene_id' => $this->faker->word(),
        ];
        $queryData['sign'] = TemuTools::makeSign($queryData);
        $res = $this->postJson(route('temu.sku-info-list'), $queryData)
            ->assertStatus(200)
            ->assertJsonFragment(['success' => true])
            ->assertJsonFragment(['cwSkuCode' => $skuString])
            ->json();
        // 只返回一个SKU
        $this->assertEquals(1, count($res['result']['skuInfoList']));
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
            'cwProviderCode' => $this->faker->word(),
            'cwProviderName' => $this->faker->word(),
            "cwCustomCode" =>  $this->temuMap->cw_custom_code,
            'platform' => 'Temu',
            "cwAccessToken" => $this->temuMap->cw_access_token,
            'interface_type' => $this->faker->word(),
            'source_app_key' => $this->faker->word(),
            'target_app_key' => $this->faker->word(),
            'scene_id' => $this->faker->word(),
        ];
        $queryData['sign'] = TemuTools::makeSign($queryData);
        $this->postJson(route('temu.commodities.commodity-list'), $queryData)
            ->assertStatus(200)
            ->assertJsonFragment(['success' => true])
            ->assertJsonFragment(['cwSkuCode' => $sku]);
    }
    /**
     * @group Temu
     * 测试商品查询成功
     */
    public function testGetCommodityDetailSuccess()
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->userId,
        ]);
        $skus = $this->temuMap->skus;
        $skus[] = $commodity->SKU;
        $this->temuMap->skus = $skus;
        $this->temuMap->save();
        $skuString = (string)$commodity->SKU;
        $queryData = [
            "cwSkuCodeList" => [$skuString],
            "cwAccessToken" => $this->temuMap->cw_access_token,
            'cwProviderCode' => $this->faker->word(),
            'cwProviderName' => $this->faker->word(),
            "cwCustomCode" =>  $this->temuMap->cw_custom_code,
            'platform' => 'Temu',
            'interface_type' => $this->faker->word(),
            'source_app_key' => $this->faker->word(),
            'target_app_key' => $this->faker->word(),
            'scene_id' => $this->faker->word(),
            'pageSize' => 50,
            'pageNo' => 1,
        ];
        $queryData['sign'] = TemuTools::makeSign($queryData);
        $res = $this->postJson(route('temu.commodities.commodity-detail'), $queryData)
            ->assertStatus(200)
            ->assertJsonFragment(['success' => true])
            ->assertJsonFragment(['cwSkuCode' => $skuString])
            ->json();
        // 只返回一个SKU
        $this->assertEquals(1, count($res['result']['skuInfoList']));
    }
}
