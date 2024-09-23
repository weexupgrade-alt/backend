<?php

namespace Tests\Unit\Jobs\Temu;

use App\Commodity;
use App\Jobs\Temu\DeliveryFeeCalcPush;
use App\Models\Temu\TemuQueryDeliveryFeeCalcBatch;
use App\Models\TemuSkuMap;
use App\Services\Temu\Tools\TemuTools;
use App\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\FeatureTestCase;

class DeliveryFeeCalcPushTest extends FeatureTestCase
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
     * 测试推送计算结果 - 成功
     */
    public function testDeliveryFeeCalcPushSuccess()
    {
        $calcBatch = factory(TemuQueryDeliveryFeeCalcBatch::class)->create([
            'user_id' => $this->user->id
        ]);
        $commodity = factory(Commodity::class)->create([
            'length' => 10,
            'width' => 10,
            'height' => 10,
            'weight' => 10,
            'user_id' => $this->user->id
        ]);
        $calcBatch->order_list = [[
            "cwSkuCode" => "{$commodity->SKU}",
            "qty" => "1",
        ]];
        $calcBatch->save();
        $calc = $calcBatch->feeCalc;
        $instance = new FakeDeliveryFeeCalcPush($calc);
        $instance->setTestFunc(function ($uri, $request, $logAppend, $pushType) {
            $this->assertEquals(config('temu.common_uri.delivery-fee-calc-push'), $uri);
            $this->assertEquals('delivery_fee_calc_push', $pushType);
            // 校验推送包含信息
            $this->assertArrayHasKey('batchGroupId', $request);
            $this->assertArrayHasKey('cwProviderCode', $request);
            $this->assertArrayHasKey('cwProviderName', $request);
            $this->assertArrayHasKey('deliveryFeeList', $request);
            // 公共参数
            $this->assertArrayHasKey('type', $request);
            $this->assertArrayHasKey('client_id', $request);
            $this->assertArrayHasKey('target_client_id', $request);
            $this->assertArrayHasKey('timestamp', $request);
            $this->assertArrayHasKey('data_type', $request);
            $this->assertArrayHasKey('sign', $request);
            // 校验费用大于 0
            $totalFee = array_get($request, 'deliveryFeeList.0.totalFee', 0);
            $this->assertTrue($totalFee > 0);
        });
        $instance->handle();
    }
}
// @codingStandardsIgnoreStart
class FakeDeliveryFeeCalcPush extends DeliveryFeeCalcPush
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
