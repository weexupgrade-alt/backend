<?php

namespace Tests\Unit\Jobs\SfExpress;

use App\Commodity;
use App\InboundOrder;
use App\Jobs\SfExpress\SfInboundOrderConfirmStatus;
use App\Models\SfExpress\SfCommodity;
use App\Models\SfExpress\SfInboundOrder;
use App\Models\SfExpress\SfUser;
use App\Services\Business\Notify\SfNotify;
use App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\Tools\SfTools;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\DB;
use Mockery;
use Tests\FeatureTestCase;
use Throwable;

/**
 * SfInboundOrderConfirmStatus Job 单元测试
 * 测试入库单确认状态处理
 */
class SfInboundOrderConfirmStatusTest extends FeatureTestCase
{
    use WithFaker;

    private int $userId = 80000;
    private string $companyCode = 'ZMT';
    private ?SfUser $sfUser = null;

    // 用于跟踪 SfNotify::sfConfirmWarn 的调用
    private static bool $sfConfirmWarnCalled = false;
    private static string $lastContent = '';
    private static ?Throwable $lastException = null;
    private static string $lastPushType = '';

    public function setUp(): void
    {
        parent::setUp();
        $this->mockUserPanel([]);
        $this->seed(TestingSeeder::class);
        config(['sf_express.test.user_id' => $this->userId]);

        // 重置静态变量
        self::$sfConfirmWarnCalled = false;
        self::$lastContent = '';
        self::$lastException = null;
        self::$lastPushType = '';

        // 创建顺丰货主
        $this->sfUser = factory(SfUser::class)->create([
            'user_id'        => $this->userId,
            'transaction_id' => SfTools::makeUniqueTransactionId(),
            'company_code'   => $this->companyCode,
            'vendor_code'    => $this->companyCode,
            'vendor_name'    => $this->companyCode,
            'active'         => true,
        ]);
    }

    /**
     * 创建测试用的入库单和顺丰入库单
     */
    private function makeInboundOrderWithSfOrder(): array
    {
        // 创建商品
        $commodity = factory(Commodity::class)->create(['user_id' => $this->userId]);

        // 创建 SfCommodity
        $sfCommodity = factory(SfCommodity::class)->create([
            'sf_user_id'     => $this->sfUser->id,
            'user_id'        => $this->userId,
            'commodity_id'   => $commodity->id,
            'transaction_id' => SfTools::makeUniqueTransactionId(),
            'company_code'   => $this->companyCode,
            'sku_no'         => 'SKU' . $this->faker->unique()->randomNumber(6, true),
            'state'          => SfCommodity::STATE_ACCEPTED,
        ]);

        // 创建入库单
        $inboundOrder = factory(InboundOrder::class)->create([
            'user_id'         => $this->userId,
            'warehouse_id'    => 1,
            'state'           => InboundOrder::STATE_RESERVED,
            'item_count'      => 10,
            'item_real_count' => 5,
        ]);

        // 创建顺丰入库单
        $sfInboundOrder = SfInboundOrder::create([
            'inbound_order_id'       => $inboundOrder->id,
            'sf_user_id'             => $this->sfUser->id,
            'user_id'                => $this->userId,
            'state'                  => SfInboundOrder::STATE_RESERVED,
            'transaction_id'         => SfTools::makeUniqueTransactionId(),
            'company_code'           => $this->companyCode,
            'warehouse_code'         => 'ZIPTO_IL1',
            'erp_order'              => 'ERP' . $this->faker->unique()->randomNumber(6, true),
            'receipt_id'             => 'RCP' . $this->faker->unique()->randomNumber(6, true),
            'erp_order_type'         => '2103',
            'sf_order_type'          => '10',
            'scheduled_receipt_date' => now(),
            'vendor_code'            => $this->companyCode,
            'close_date'             => null,
            'put_away_date'          => now(),
            'details'                => [
                'detail' => [
                    [
                        'sku_no'             => $sfCommodity->sku_no,
                        'qty'                => 10,
                        'erp_order_line_num' => '10',
                    ],
                ],
            ],
        ]);

        return [$inboundOrder, $sfInboundOrder, $sfCommodity];
    }

    /**
     * @group SfExpress
     * test - 验证当顺丰入库单被软删除时，Job 直接返回而不执行后续逻辑
     */
    public function testHandleReturnsEarlyWhenSfInboundOrderIsSoftDeleted(): void
    {
        [$inboundOrder, $sfInboundOrder] = $this->makeInboundOrderWithSfOrder();

        // 软删除顺丰入库单
        $sfInboundOrder->delete();
        $sfInboundOrder->refresh();

        // 创建 Job 实例
        $job = new SfInboundOrderConfirmStatus($sfInboundOrder);

        // 验证软删除状态
        $this->assertSoftDeleted('sf_inbound_orders', ['id' => $sfInboundOrder->id]);

        // 执行 Job
        $job->handle();

        // 验证没有异常抛出，Job 应该直接返回
        $this->assertTrue(true); // 如果没有异常，测试通过
    }

    /**
     * @group SfExpress
     * test - 验证当确认处理抛出异常时的错误处理逻辑
     */
    public function testHandleCatchesThrowableAndHandlesErrorCorrectly(): void
    {
        [$InboundOrder, $sfInboundOrder] = $this->makeInboundOrderWithSfOrder();

        // Mock 异常情况
        DB::shouldReceive('transaction')
            ->once()
            ->andThrow(new \Exception('Test Exception'));

        // Mock SfNotify::sfConfirmWarn 静态方法
        $sfNotifyMock = Mockery::mock('alias:' . SfNotify::class);
        $sfNotifyMock->expects('sfConfirmWarn')
            ->with(
                Mockery::type('string'), // JSON 字符串
                Mockery::type(\Exception::class), // 异常对象
                'inbound-order-confirm-fail' // pushType
            );

        $job = new SfInboundOrderConfirmStatus($sfInboundOrder);
        $job->handle();

        // 验证异常处理后的状态更新
        $sfInboundOrder->refresh();
        $this->assertEquals(SfInboundOrder::DELETE_REASON_SYSTEM_CONFIRM_FAIL, $sfInboundOrder->abnormal_reason);
    }

    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }
}
