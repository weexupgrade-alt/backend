<?php

namespace Tests\Unit\Jobs\Temu;

use App\Commodity;
use App\Jobs\Temu\SkuInfoChangePush;
use App\Models\TemuSkuMap;
use App\Services\Temu\Tools\TemuTools;
use App\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\Queue;
use Tests\FeatureTestCase;

class SkuInfoChangePushTest extends FeatureTestCase
{
    use WithFaker;
    use RefreshDatabase;

    private $user;
    private $commodity;
    private $temuMap;

    public function setUp(): void
    {
        parent::setUp();
        $this->mockUserPanel();
        $this->seed(TestingSeeder::class);
        $temuMap = factory(TemuSkuMap::class)->create();
        $temuMap->cw_access_token = TemuTools::makeToken($temuMap->user_id);
        $temuMap->save();
        $this->temuMap = $temuMap;
        $user = User::find($temuMap->user_id);
        $user->email_verify = true;
        $user->confirmed_clause = true;
        $user->save();
        $this->user = $user;
        $sku = array_get($temuMap->skus, 0);
        $this->commodity = Commodity::where('SKU', $sku)->first();
    }

    /**
     * @group Temu
     * 测试更新商品信息触发推送 - 成功
     */
    public function testUpdateCommodityInfoChangePushSuccess()
    {
        Queue::fake();
        $updateData = $this->commodity->toArray();
        $updateData['length'] = $this->faker->numberBetween(1, 20);
        $this->signIn($this->user)->patchJson(
            route('home.commodities.update', ['commodity' => $this->commodity->id]),
            $updateData
        )->assertOk();
        Queue::assertPushedOn('temu:sku-info-change', SkuInfoChangePush::class);
    }
    /**
     * @group Temu
     * 测试商品信息推送 - 成功
     */
    public function testSkuInfoChangePushSuccess()
    {
        $commodityData = $this->commodity->toArray();
        $instance = new FakeSkuInfoChangePush($this->commodity->id, $this->commodity->user_id, $commodityData, $commodityData);
        $instance->setTestFunc(function ($uri, $request, $logAppend, $pushType) {
            $this->assertEquals(config('temu.common_uri.sku-change-info-push'), $uri);
            $this->assertEquals('sku_info_change_push', $pushType);
            // 校验推送包含信息
            $this->assertArrayHasKey('cwProviderCode', $request);
            $this->assertArrayHasKey('cwProviderName', $request);
            $this->assertArrayHasKey('cwSkuCode', $request);
            $this->assertArrayHasKey('cwCustomCode', $request);
            $this->assertArrayHasKey('cnName', $request);
            $this->assertArrayHasKey('name', $request);
            $this->assertArrayHasKey('length', $request);
            $this->assertArrayHasKey('width', $request);
            $this->assertArrayHasKey('height', $request);
            $this->assertArrayHasKey('weight', $request);
            // 公共参数
            $this->assertArrayHasKey('type', $request);
            $this->assertArrayHasKey('client_id', $request);
            $this->assertArrayHasKey('target_client_id', $request);
            $this->assertArrayHasKey('timestamp', $request);
            $this->assertArrayHasKey('data_type', $request);
            $this->assertArrayHasKey('sign', $request);
        });
        $instance->handle();
    }
}
// @codingStandardsIgnoreStart
class FakeSkuInfoChangePush extends SkuInfoChangePush
{
    private $testFunc;
    /**
     * 重写sendRequest方法，校验传参
     */
    public function sendRequest(string $uri, array $request, array $logAppend, string $pushType):?array
    {
        if(is_callable($this->testFunc)){
            return call_user_func($this->testFunc, $uri, $request, $logAppend, $pushType);
        }
    }
    public function setTestFunc($func){
        $this->testFunc = $func;
    }
}
// @codingStandardsIgnoreEnd
