<?php

namespace Tests\Feature\Http\Controllers\Api\Temu;

use App\Commodity;
use App\Models\TemuSkuMap;
use App\OutboundOrder;
use App\Services\Business\ThirdpartyLogicServices\Service\Temu\Tools\TemuTools;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\FeatureTestCase;

class CommoditiesControllerTest extends FeatureTestCase
{
    use WithFaker;

    private $userId;
    private $temuMap;

    public function setUp(): void
    {
        parent::setUp();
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
    public function testSkuInfoListSuccess()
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
    public function testSkuInfoListWhenSkuSuccess()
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
     * 测试商品查询成功（新）
     */
    public function testSkuInfoListWhenSkuEmpty()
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

        $commodity = Commodity::query()->where(['SKU' => $skuString])->first();
        $commodity->state = 'disabled';
        $commodity->save();

        $res = $this->postJson(route('temu.sku-info-list'), $queryData)
            ->assertStatus(200)
            ->assertJsonFragment(['success' => true])
            ->json();
        // 商品禁用了， 返回了 0个 数据
        $this->assertEquals(0, count($res['result']['skuInfoList']));
    }
    /**
     * @group Temu
     * 测试库存查询成功(旧)
     */
    public function testCommodityListSuccess()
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
        $resposne = $this->postJson(route('temu.commodities.commodity-list'), $queryData);
        $this->assertCount(1, $resposne->json()['result']['skuInfoList']);
        $resposne->assertStatus(200)
            ->assertJsonFragment(['success' => true])
            ->assertJsonFragment(['cwSkuCode' => $sku]);
    }
    /**
     * @group Temu
     * 测试库存查询成功(旧)
     */
    public function testCommodityListWhenCommodityEmpty()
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

        $commodity = Commodity::query()->where(['SKU' => $sku])->first();
        $commodity->state = 'disabled';
        $commodity->save();

        $resposne = $this->postJson(route('temu.commodities.commodity-list'), $queryData);
        $resposne->assertOk();
        $this->assertCount(0, $resposne->json()['result']['skuInfoList']);
    }
    /**
     * @group Temu
     * 测试商品查询成功
     */
    public function testCommodityDetailSuccess()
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
    /**
     * @group Temu
     * 测试商品查询成功
     */
    public function testCommodityDetailWhenCommodityEmpty()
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

        $commodity = Commodity::query()->where(['SKU' => $skuString])->first();
        $commodity->state = 'disabled';
        $commodity->save();

        $res = $this->postJson(route('temu.commodities.commodity-detail'), $queryData)
            ->assertStatus(200)
            ->assertJsonFragment(['success' => true])
            ->json();
        // 只返回一个SKU
        $this->assertEquals(0, count($res['result']['skuInfoList']));
    }

    public function testOutboundSkuInfoSuccess()
    {
        $trackingNo = 'Z123456789';
        $order = factory(OutboundOrder::class)->create([
            'tracking_no' => $trackingNo,
            'user_id' => $this->userId,
        ]);

        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->userId
        ]);
        $order->items()->create([
            'commodity_id' => $commodity->id,
            'count' => 10,
        ]);

        $queryData = [
            "trackingNumber" => $trackingNo,
            "cwAccessToken" => $this->temuMap->cw_access_token,
            'cwProviderCode' => $this->faker->word(),
            "cwCustomCode" =>  $this->temuMap->cw_custom_code,
            'interface_type' => $this->faker->word(),
            'source_app_key' => $this->faker->word(),
            'target_app_key' => $this->faker->word(),
            'scene_id' => $this->faker->word(),
        ];
        $queryData['sign'] = TemuTools::makeSign($queryData);

        $res = $this->postJson(route('temu.commodities.outbound-sku-info'), $queryData);
        $res->assertOk();
        $json = $res->json();
        $this->assertEquals(10, $json['result']['skuInfoList'][0]['shippedQuantity']);
        $this->assertEquals($commodity->SKU, $json['result']['skuInfoList'][0]['cwSkuCode']);
    }

    public function testOutboundSkuInfoWhenOrderEmpty()
    {
        $trackingNo = 'Z123456789';

        $queryData = [
            "trackingNumber" => $trackingNo,
            "cwAccessToken" => $this->temuMap->cw_access_token,
            'cwProviderCode' => $this->faker->word(),
            "cwCustomCode" =>  $this->temuMap->cw_custom_code,
            'interface_type' => $this->faker->word(),
            'source_app_key' => $this->faker->word(),
            'target_app_key' => $this->faker->word(),
            'scene_id' => $this->faker->word(),
        ];
        $queryData['sign'] = TemuTools::makeSign($queryData);

        $res = $this->postJson(route('temu.commodities.outbound-sku-info'), $queryData);
        $res->assertOk();
        $json = $res->json();
        $this->assertCount(0, $json['result']['skuInfoList']);
    }
}
