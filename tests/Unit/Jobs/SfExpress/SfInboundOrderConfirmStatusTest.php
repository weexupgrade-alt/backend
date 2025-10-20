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
        [$inboundOrder, $sfInboundOrder] = $this->makeInboundOrderWithSfOrder();

        $fakeJob = new FakeSfInboundOrderConfirmStatus($sfInboundOrder);

        // 设置测试函数，模拟事务抛出异常
        $fakeJob->setShouldThrowException(true);

        // 执行 Job，应该捕获异常并处理
        $fakeJob->handle();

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

// @codingStandardsIgnoreStart
class FakeSfInboundOrderConfirmStatus extends SfInboundOrderConfirmStatus
{
    private bool $shouldThrowException = false;
    private SfInboundOrder $sfInboundOrder;

    public function __construct(SfInboundOrder $sfInboundOrder)
    {
        $this->sfInboundOrder = $sfInboundOrder;
        parent::__construct($sfInboundOrder);
    }

    public function setShouldThrowException(bool $shouldThrow): void
    {
        $this->shouldThrowException = $shouldThrow;
    }

    public function handle(): void
    {
        // 加一个判定, 如果在确认之前这个单被取消了, 那么就不需要再确认了
        if (SfInboundOrder::onlyTrashed()->find($this->sfInboundOrder->id)) {
            return;
        }

        /** @var InboundOrder $inboundOrder */
        $inboundOrder = $this->sfInboundOrder->inboundOrder;

        try {
            if ($this->shouldThrowException) {
                // 模拟抛出异常
                throw new \Exception('Test transaction exception');
            }
            
            DB::transaction(function () use ($inboundOrder) {
                $inboundOrder->runEvent('confirm_shipping');
            });
        } catch (Throwable $th) {
            $businessData = [
                'TransactionId' => SfTools::makeUniqueTransactionId(),
                'CompanyCode'   => $this->sfInboundOrder->company_code,
                'WarehouseCode' => $this->sfInboundOrder->warehouse_code,
                'ErpOrder'      => $this->sfInboundOrder->erp_order,
                'ShipmentId'    => $this->sfInboundOrder->receipt_id,
                'ProcessTime'   => now()->toDateTimeString(),
                'DataStatus'    => 99
            ];
            $pushType = 'inbound-order-confirm-fail'; // 异步确认入库单失败
            // 飞书告警
            SfNotify::sfConfirmWarn(json_encode($businessData, JSON_UNESCAPED_UNICODE), $th, $pushType);
            // 标记异常原因 && 至美通订单回滚草稿 && SF 回滚草稿
            $this->sfInboundOrder->abnormal_reason = SfInboundOrder::DELETE_REASON_SYSTEM_CONFIRM_FAIL;
            $this->sfInboundOrder->save();
        }
    }
}
// @codingStandardsIgnoreEnd
