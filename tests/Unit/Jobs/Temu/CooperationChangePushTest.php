<?php

namespace Tests\Unit\Jobs\Temu;

use App\Commodity;
use App\Jobs\Temu\CooperationChangePush;
use App\Models\Temu\TemuCooperationTrace;
use App\Models\TemuSkuMap;
use App\Services\Temu\Tools\TemuTools;
use App\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\Queue;
use Tests\FeatureTestCase;

class CooperationChangePushTest extends FeatureTestCase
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
     * 测试创建合作意向推送 - 成功
     */
    public function testCooperationPushSuccess()
    {
        Queue::fake();
        $trace = factory(TemuCooperationTrace::class)->create();
        $trace->runEvent('create');
        Queue::assertPushedOn('temu:cooperation-change-push', CooperationChangePush::class);
    }
    /**
     * @group Temu
     * 测试合作意向推送信息 - 成功
     */
    public function testCooperationChangePushSuccess()
    {
        $trace = factory(TemuCooperationTrace::class)->create();
        $instance = new FakeCooperationChangePush('from', 'to', $trace);
        $instance->setTestFunc(function ($uri, $request, $logAppend, $pushType) {
            $this->assertEquals(config('temu.common_uri.cooperation-change-push'), $uri);
            $this->assertEquals('cooperation_change_push', $pushType);
            // 校验推送包含信息
            $this->assertArrayHasKey('intentionTraceSn', $request);
            $this->assertArrayHasKey('cwProviderCode', $request);
            $this->assertArrayHasKey('cwProviderName', $request);
            $this->assertArrayHasKey('status', $request);
            $this->assertArrayHasKey('statusChangeTs', $request);
            $this->assertArrayHasKey('remark', $request);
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
class FakeCooperationChangePush extends CooperationChangePush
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
