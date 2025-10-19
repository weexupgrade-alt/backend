<?php
// phpcs:ignoreFile

namespace Tests\Unit\Jobs\SfExpress;

use App\Commodity;
use App\InventoryLog;
use App\Jobs\SfExpress\SfInventoryChangePush;
use App\Models\SfExpress\SfCommodity;
use App\Models\SfExpress\SfUser;
use App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\Tools\SfTools;
use App\WarehouseInventoryLog;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\Queue;
use Tests\FeatureTestCase;

class SfInventoryChangePushTest extends FeatureTestCase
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
        // 使用测试用户ID，确保工具方法走测试配置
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

        // 创建 SfCommodity 记录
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

    private function makeLog(array $overrides = []): WarehouseInventoryLog
    {
        $base = [
            'warehouse_id'    => 1, // TestingSeeder 中存在 IL1(id=1)
            'change_method'   => InventoryLog::CHANGE_METHOD_RETURN_ORDER,
            'event'           => 'commodity-storage-change',
            'add_quantity'    => 5,
            'deduce_quantity' => 0,
            'before_quantity' => 10,
            'after_quantity'  => 15,
            'commodity_id'    => $this->commodity?->id ?? 0,
            'user_id'         => $this->userId,
            'request_id'      => 'REQ' . $this->faker->randomNumber(6, true),
            'remark'          => 'ORDER' . $this->faker->randomNumber(6, true),
        ];
        return factory(WarehouseInventoryLog::class)->create(array_replace($base, $overrides));
    }

    /**
     * @group SfExpress
     * 成功构建 XML 并发起请求：校验 pushType、uri、签名、XML 内容与日志附加字段
     */
    public function testHandleSendsRequestWithCorrectPayload(): void
    {
        $log = $this->makeLog();

        $job = new FakeSfInventoryChangePush($log);
        $job->setTestFunc(function (array $request, array $logAppend, string $pushType, string $uri) use ($log) {
            // pushType 与 uri
            $this->assertSame(config('sf_express.common_service.sf-inventory-change-push.push_type'), $pushType);
            $this->assertSame(config('sf_express.common_service.sf-inventory-change-push.uri'), $uri);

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
            $this->assertSame(config('sf_express.common_service.sf-inventory-change-push.service'), $service);

            $bodyKey = config('sf_express.common_service.sf-inventory-change-push.body');
            $body = $req['Body'][$bodyKey] ?? [];
            $this->assertNotEmpty($body);
            $this->assertSame(SfTools::getSfSysCode(), $body['SysCode'] ?? '');

            $inv = $body['Inventorys']['Inventory'] ?? [];
            $this->assertNotEmpty($inv);
            $this->assertSame($this->sfCommodity->company_code, $inv['CompanyCode'] ?? null);
            // 仓库反向映射：IL1 -> ZIPTO_IL1
            $this->assertSame('ZIPTO_IL1', $inv['WarehouseCode'] ?? null);
            $this->assertSame($this->sfCommodity->sku_no, $inv['SkuNo'] ?? null);
            $this->assertEquals($log->before_quantity, (int)($inv['BeforeOnHandQty'] ?? 0));
            $this->assertEquals($log->after_quantity, (int)($inv['AfterOnHandQty'] ?? 0));
            $this->assertEquals(5, (int)($inv['Quantity'] ?? 0));
            $this->assertSame('TO', $inv['Direction'] ?? null);
            $this->assertEquals(40, (int)($inv['ActivityType'] ?? 0));

            // 附加日志信息
            $this->assertSame($this->sfCommodity->company_code, $logAppend['sf_company_code'] ?? null);
            $this->assertEquals($log->user_id, $logAppend['user_id'] ?? null);
            $this->assertEquals($log->commodity_id, $logAppend['commodity_id'] ?? null);
            $this->assertEquals($log->warehouse_id, $logAppend['warehouse_id'] ?? null);
            $this->assertEquals($log->id, $logAppend['warehouse_inventory_log_id'] ?? null);
            $this->assertEquals($this->sfCommodity->id, $logAppend['sf_commodity_id'] ?? null);

            return ['success' => true];
        });

        // 执行
        $job->handle();
        $this->assertTrue($job->called);
        $this->assertNotEmpty($job->seen);
    }

    /**
     * @group SfExpress
     * 当不存在 SfCommodity 记录时，handle 应直接返回且不调用 sendRequest
     */
    public function testHandleReturnsEarlyWhenSfCommodityMissing(): void
    {
        $log = $this->makeLog([
            'commodity_id' => 99999999, // 不存在的 commodity 映射
        ]);

        $called = false;
        $job = new FakeSfInventoryChangePush($log);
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
     * change_method 不在白名单时不推送
     */
    public function testSkipWhenChangeMethodNotRecognized(): void
    {
        $log = $this->makeLog([
            'change_method' => 'invalid-method',
        ]);

        $job = new FakeSfInventoryChangePush($log);
        $job->setTestFunc(function () {
            $this->fail('sendRequest should not be called for invalid change_method');
        });

        $job->handle();
        $this->assertFalse($job->called);
    }

    /**
     * @group SfExpress
     * 出库方向：扣减库存时 Quantity 为负数，Direction 为 FROM
     */
    public function testNegativeQuantityOutbound(): void
    {
        $log = $this->makeLog([
            'add_quantity'    => 0,
            'deduce_quantity' => 3,
            'before_quantity' => 15,
            'after_quantity'  => 12,
            // 使用一个允许推送的扣减类型，且不会触发出库单查询分支
            'change_method'   => InventoryLog::CHANGE_METHOD_COMMODITY_DISCARD,
        ]);

        $job = new FakeSfInventoryChangePush($log);
        $job->setTestFunc(function (array $request) {
            $arr = SfTools::xmlToArray($request['logistics_interface']);
            $bodyKey = config('sf_express.common_service.sf-inventory-change-push.body');
            $inv = $arr['Request']['Body'][$bodyKey]['Inventorys']['Inventory'] ?? [];
            $this->assertNotEmpty($inv);
            $this->assertEquals(-3, (int)($inv['Quantity'] ?? 0));
            $this->assertSame('FROM', $inv['Direction'] ?? null);
            $this->assertEquals(40, (int)($inv['ActivityType'] ?? 0));
            return ['success' => true];
        });

        $job->handle();
        $this->assertTrue($job->called);
    }

    /**
     * @group SfExpress
     * 创建库存变动日志后，应将 SfInventoryChangePush 推入队列（断言队列名与 Job 类）
     */
    public function testWarehouseInventoryChangePushQueued(): void
    {
        Queue::fake();

        // 创建一条库存变动日志，满足 dispatch 条件：用户为顺丰测试用户 + 仓库在支持列表
        $this->makeLog([
            'change_method' => InventoryLog::CHANGE_METHOD_RETURN_ORDER, // 任意允许的变动类型，这里与派发无关
        ]);

        Queue::assertPushedOn('sf-express:inventory-change', SfInventoryChangePush::class);
    }
}

// @codingStandardsIgnoreStart
class FakeSfInventoryChangePush extends SfInventoryChangePush
{
    public array $seen = [];
    public bool $called = false;
    private $testFunc;

    public function __construct(WarehouseInventoryLog $data)
    {
        parent::__construct($data);
    }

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
