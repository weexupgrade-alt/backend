<?php

namespace Tests\Commands\Sys\SfExpress\Inbound;

use App\InboundOrder;
use App\Jobs\SfExpress\SfInboundOrderDetailPush;
use App\Models\SfExpress\SfInboundOrder;
use App\Models\SfExpress\SfUser;
use App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\Tools\SfTools;
use App\Services\Internal\Notify\Feishu;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\Queue;
use Tests\FeatureTestCase;

/**
 * InboundClosingTimeoutCheck 命令单元测试
 * 测试 SF 入库单关单超时检查命令
 */
class InboundClosingTimeoutCheckTest extends FeatureTestCase
{
    use WithFaker;

    private int $userId = 80000;
    private string $companyCode = 'ZMT';
    private ?SfUser $sfUser = null;

    public function setUp(): void
    {
        parent::setUp();
        $this->mockUserPanel([]);
        $this->seed(TestingSeeder::class);
        config(['sf_express.test.user_id' => $this->userId]);

        // Mock 飞书通知
        $this->mock(Feishu::class, function ($mock) {
            $mock->shouldReceive('sendNotifyText')->withAnyArgs();
        });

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
     *
     * @param array $inboundOrderOverrides
     * @param array $sfInboundOrderOverrides
     * @return array [$inboundOrder, $sfInboundOrder]
     */
    private function makeInboundOrderWithSfOrder(array $inboundOrderOverrides = [], array $sfInboundOrderOverrides = []): array
    {
        // 创建入库单
        $inboundOrderBase = [
            'user_id'        => $this->userId,
            'warehouse_id'   => 1,
            'state'          => InboundOrder::STATE_ON_SHELVES,
            'item_count'     => 10,
            'item_real_count' => 10,
        ];
        $inboundOrder = factory(InboundOrder::class)->create(array_replace($inboundOrderBase, $inboundOrderOverrides));

        // 创建顺丰入库单
        $sfInboundOrderBase = [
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
            'put_away_date'          => now()->subDays(15), // 默认15天前上架
            'details'                => [
                'detail' => [
                    [
                        'sku_no' => 'SKU' . $this->faker->unique()->randomNumber(6, true),
                        'qty'    => 10,
                    ],
                ],
            ],
        ];
        $sfInboundOrder = SfInboundOrder::create(array_replace($sfInboundOrderBase, $sfInboundOrderOverrides));

        return [$inboundOrder, $sfInboundOrder];
    }

    /**
     * @group SfExpress
     * test - 没有超时订单时不执行任何操作
     */
    public function testHandleWithNoExpiredOrders(): void
    {
        Queue::fake();

        // 创建一个未超时的订单（10天前上架）
        $this->makeInboundOrderWithSfOrder([], [
            'put_away_date' => now()->subDays(10),
        ]);

        // 执行命令
        $this->artisan('sys:sf:check:inbound-closing-timeout')->assertExitCode(0);

        // 断言 - 不应该推送任何Job
        Queue::assertNotPushed(SfInboundOrderDetailPush::class);
    }

    /**
     * @group SfExpress
     * test - 验证命令能正确识别超时订单
     */
    public function testGetExpiredOrders(): void
    {
        // 创建一个超时的订单（15天前上架）
        [$inboundOrder, $sfInboundOrder] = $this->makeInboundOrderWithSfOrder([], [
            'put_away_date' => now()->subDays(15)->startOfDay()->toDateTimeString(),
        ]);

        // 创建一个未超时的订单（10天前上架）
        [$inboundOrder2, $sfInboundOrder2] = $this->makeInboundOrderWithSfOrder([], [
            'put_away_date' => now()->subDays(10)->startOfDay()->toDateTimeString(),
        ]);

        // 创建命令实例并调用 getExpiredOrders 方法
        $command = new \App\Console\Commands\Sys\SfExpress\Inbound\InboundClosingTimeoutCheck();
        $expiredOrders = $this->invokePrivateMethod($command, 'getExpiredOrders');

        // 断言 - 应该只有1个超时订单
        $this->assertCount(1, $expiredOrders);
        $this->assertEquals($sfInboundOrder->id, $expiredOrders->first()->id);
    }

    /**
     * @group SfExpress
     * test - 验证已关单的订单不会被查询到
     */
    public function testGetExpiredOrdersIgnoresClosedOrders(): void
    {
        // 创建超时但已关单的订单
        $this->makeInboundOrderWithSfOrder([], [
            'put_away_date' => now()->subDays(15)->startOfDay()->toDateTimeString(),
            'close_date'    => now()->subDay(),
        ]);

        // 创建超时且未关单的订单
        [$inboundOrder, $sfInboundOrder] = $this->makeInboundOrderWithSfOrder([], [
            'put_away_date' => now()->subDays(15)->startOfDay()->toDateTimeString(),
            'close_date'    => null,
        ]);

        // 创建命令实例并调用 getExpiredOrders 方法
        $command = new \App\Console\Commands\Sys\SfExpress\Inbound\InboundClosingTimeoutCheck();
        $expiredOrders = $this->invokePrivateMethod($command, 'getExpiredOrders');

        // 断言 - 应该只有1个未关单的订单
        $this->assertCount(1, $expiredOrders);
        $this->assertEquals($sfInboundOrder->id, $expiredOrders->first()->id);
    }

    /**
     * @group SfExpress
     * test - 验证未上架的订单不会被查询到
     */
    public function testGetExpiredOrdersIgnoresOrdersWithoutPutAwayDate(): void
    {
        // 创建未上架的订单（即使创建时间很久）
        $this->makeInboundOrderWithSfOrder([], [
            'put_away_date' => null,
            'created_at'    => now()->subDays(30),
        ]);

        // 创建命令实例并调用 getExpiredOrders 方法
        $command = new \App\Console\Commands\Sys\SfExpress\Inbound\InboundClosingTimeoutCheck();
        $expiredOrders = $this->invokePrivateMethod($command, 'getExpiredOrders');

        // 断言 - 应该没有订单
        $this->assertCount(0, $expiredOrders);
    }

    /**
     * @group SfExpress
     * test - 验证命令整体执行流程
     */
    public function testHandleCommandExecution(): void
    {
        // 创建超时订单
        $this->makeInboundOrderWithSfOrder([], [
            'put_away_date' => now()->subDays(15)->startOfDay()->toDateTimeString(),
        ]);

        // 执行命令验证不会报错
        $this->artisan('sys:sf:check:inbound-closing-timeout')->assertExitCode(0);
    }
}
