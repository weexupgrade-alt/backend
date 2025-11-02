<?php

namespace Tests\Unit\Jobs\SfExpress;

use App\Commodity;
use App\Jobs\SfExpress\SfSkuInfoChangePush;
use App\Models\SfExpress\SfCommodity;
use App\Models\SfExpress\SfUser;
use App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\Tools\SfTools;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\Queue;
use App\User;
use Tests\FeatureTestCase;

class SfSkuInfoChangePushTest extends FeatureTestCase
{
    use WithFaker;

    private int $userId = 80000;
    private string $companyCode = 'ZMT';
    private ?Commodity $commodity = null;
    private ?SfCommodity $sfCommodity = null;

    public function setUp(): void
    {
        parent::setUp();
        $this->mockUserPanel([]);
        $this->seed(TestingSeeder::class);
        // 确保中间件/工具方法取到测试用户
        config(['sf_express.test.user_id' => $this->userId]);

        // 创建顺丰货主
        $sfUser = factory(SfUser::class)->create([
            'user_id'        => $this->userId,
            'transaction_id' => SfTools::makeUniqueTransactionId(),
            'company_code'   => $this->companyCode,
            'vendor_code'    => $this->companyCode,
            'vendor_name'    => $this->companyCode,
            'active'         => true,
        ]);

        // 创建系统商品供 sf_commodities 关联
        $this->commodity = factory(Commodity::class)->create([
            'user_id' => $this->userId,
        ]);

        // 默认创建一个 SfCommodity 记录（部分测试会覆盖为无记录场景）
        $this->sfCommodity = SfCommodity::create([
            'sf_user_id'     => $sfUser->id,
            'user_id'        => $this->userId,
            'commodity_id'   => $this->commodity->id,
            'transaction_id' => SfTools::makeUniqueTransactionId(),
            'company_code'   => $this->companyCode,
            'sku_no'         => 'SKU' . $this->faker->unique()->randomNumber(6, true),
            'item_name'      => 'Item ' . $this->faker->word,
            'state'          => SfCommodity::STATE_ACCEPTED,
        ]);
    }

    /**
     * @group SfExpress
     * 成功构建 XML 并发起请求：校验 pushType、uri、签名、XML 内容与日志附加字段
     */
    public function testHandleSendsRequestWithCorrectPayload(): void
    {
        // @codingStandardsIgnoreStart
        $newData = [
            'declareChineseName' => '测试商品',
            'length'             => 12.3,
            'width'              => 4.5,
            'height'             => 6.7,
            'weight'             => 1500, // g -> 1.5 kg
        ];
        // @codingStandardsIgnoreEnd
        $updateData = $newData;

        $job = new FakeSfSkuInfoChangePush($this->commodity->id, $this->userId, $updateData, $newData);
        $job->setTestFunc(function (array $request, array $logAppend, string $pushType, string $uri) {
            // pushType 与 uri
            $this->assertSame(config('sf_express.common_service.sku-change-info-push.push_type'), $pushType);
            $this->assertSame(config('sf_express.common_service.sku-change-info-push.uri'), $uri);

            // 基本请求参数存在且签名正确
            $this->assertArrayHasKey('logistics_interface', $request);
            $this->assertArrayHasKey('sys_code', $request);
            $this->assertArrayHasKey('data_digest', $request);
            $this->assertSame(SfTools::getSfSysCode(), $request['sys_code']);
            $this->assertSame(SfTools::makeSign($request['logistics_interface']), $request['data_digest']);

            // 解析 XML 并校验内容
            $arr = SfTools::xmlToArray($request['logistics_interface']);
            $req = $arr['Request'] ?? [];
            $service = $req['_attr']['service'] ?? '';
            $this->assertSame(config('sf_express.common_service.sku-change-info-push.service'), $service);

            $bodyKey = config('sf_express.common_service.sku-change-info-push.body');
            $body = $req['Body'][$bodyKey] ?? [];
            $this->assertNotEmpty($body);
            $this->assertSame(SfTools::getSfSysCode(), $body['SysCode'] ?? '');

            $item = $body['Items']['Item'] ?? [];
            $this->assertNotEmpty($item);
            $this->assertSame($this->sfCommodity->company_code, $item['CompanyCode'] ?? null);
            $this->assertSame($this->sfCommodity->sku_no, $item['SkuNo'] ?? null);
            // @codingStandardsIgnoreStart
            $this->assertSame('测试商品', $item['ItemName'] ?? null);
            // @codingStandardsIgnoreEnd
            // 长宽高
            $this->assertEquals(12.3, (float)($item['Length'] ?? 0));
            $this->assertEquals(4.5, (float)($item['Width'] ?? 0));
            $this->assertEquals(6.7, (float)($item['Height'] ?? 0));
            // 重量（比较 float，避免 1.5 vs 1.500 的字符串差异）
            $this->assertEquals(SfTools::transferWeight(1500), (float)($item['Weight'] ?? 0));

            // 附加日志信息
            $this->assertSame($this->sfCommodity->company_code, $logAppend['sf_company_code'] ?? null);
            $this->assertEquals($this->sfCommodity->user_id, $logAppend['user_id'] ?? null);
            $this->assertEquals($this->sfCommodity->sf_user_id, $logAppend['sf_user_id'] ?? null);
            $this->assertEquals($this->sfCommodity->id, $logAppend['sf_commodity_id'] ?? null);
            $this->assertEquals($this->sfCommodity->commodity_id, $logAppend['commodity_id'] ?? null);

            return ['success' => true];
        });

        // 执行
        $job->handle();
        $this->assertTrue($job->called);
        // 确认 sendRequest 被调用，且捕获了数据
        $this->assertNotEmpty($job->seen);
    }

    /**
     * @group SfExpress
     * 当不存在 SfCommodity 记录时，handle 应直接返回且不调用 sendRequest
     */
    public function testHandleReturnsEarlyWhenSfCommodityMissing(): void
    {
        // 删除 setUp 创建的 SfCommodity，模拟缺失
        SfCommodity::where('id', $this->sfCommodity->id)->delete();

        $called = false;
        // @codingStandardsIgnoreStart
        $newData = [
            'declareChineseName' => '无效',
            'length'             => 1,
            'width'              => 1,
            'height'             => 1,
            'weight'             => 100,
        ];
        // @codingStandardsIgnoreEnd
        $updateData = $newData;

        $job = new FakeSfSkuInfoChangePush($this->commodity->id, $this->userId, $updateData, $newData);
        $job->setTestFunc(function () use (&$called) {
            $called = true; // 若被调用，标记为 true
            return null;
        });

        $job->handle();
        $this->assertFalse($called, 'sendRequest should not be called when SfCommodity is missing');
        $this->assertFalse($job->called);
    }

    /**
     * @group SfExpress
     * 重量转换规则校验（g -> kg 保留三位，内部以 float 比较）
     */
    public function testWeightConversionAppliedInXml(): void
    {
        $grams = 3456; // 3.456 kg
        // @codingStandardsIgnoreStart
        $newData = [
            'declareChineseName' => '重量校验',
            'length'             => 1,
            'width'              => 1,
            'height'             => 1,
            'weight'             => $grams,
        ];
        // @codingStandardsIgnoreEnd
        $updateData = $newData;

        $seenWeight = null;

        $job = new FakeSfSkuInfoChangePush($this->commodity->id, $this->userId, $updateData, $newData);
        $job->setTestFunc(function (array $request) use (&$seenWeight) {
            $arr = SfTools::xmlToArray($request['logistics_interface']);
            $item = $arr['Request']['Body'][config('sf_express.common_service.sku-change-info-push.body')]['Items']['Item'] ?? [];
            $seenWeight = (float)($item['Weight'] ?? 0);
            return ['success' => true];
        });

        $job->handle();
        $this->assertNotNull($seenWeight);
        $this->assertEquals(SfTools::transferWeight($grams), $seenWeight);
    }

    /**
     * @group SfExpress
     * 更新商品信息后，应将 SfSkuInfoChangePush 推入队列（断言队列名与 Job 类）
     */
    public function testUpdateCommodityInfoChangePushQueued(): void
    {
        Queue::fake();

        // 确保登录用户可正常访问更新路由
        $user = User::find($this->userId);

        $updateData = $this->commodity->toArray();
        // 轻微变更字段，避免严格依赖服务层逻辑
        $updateData['name'] = 'Rename ' . $this->faker->word;

        $this->signIn($user)->patchJson(
            route('home.commodities.update', ['commodity' => $this->commodity->id]),
            $updateData
        )->assertOk();

        Queue::assertPushedOn('sf-express:sku-info-change', SfSkuInfoChangePush::class);
    }
}

// @codingStandardsIgnoreStart
class FakeSfSkuInfoChangePush extends SfSkuInfoChangePush
{
    public array $seen = [];
    public bool $called = false;
    private $testFunc;

    /**
     * 重写 sendRequest，拦截并允许自定义断言
     */
    public function sendRequest(array $request, array $logAppend, string $pushType, string $uri): ?array
    {
        $this->called = true;
        $this->seen = compact('request', 'logAppend', 'pushType', 'uri');
        if (is_callable($this->testFunc)) {
            return call_user_func($this->testFunc, $request, $logAppend, $pushType, $uri);
        }
        return null;
    }

    public function setTestFunc(callable $func): void
    {
        $this->testFunc = $func;
    }
}
// @codingStandardsIgnoreEnd
