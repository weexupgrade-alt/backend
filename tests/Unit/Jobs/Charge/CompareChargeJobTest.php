<?php

namespace Tests\Unit\Jobs\Charge;

use App\Exceptions\LogicException;
use App\InboundOrder;
use App\Jobs\Charge\CompareChargeJob;
use App\OrderAddress;
use App\OutboundOrder;
use App\ReturnOrder;
use App\ReturnPlanEntry;
use App\ReturnPlanEntryError;
use App\Services\Notify\Feishu;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;
use Tests\Traits\MockData;

class CompareChargeJobTest extends TestCase
{
    // use DatabaseTransactions;
    use MockData;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        // mock user_panel service 数据
        $this->mock("user_panel", function ($mock) {

            //第一次用户状态返回active 第二次返回limited
            $mock->shouldReceive('getUser')->withAnyArgs()->andReturn(
                [
                    'status' => 'active'
                ],
            );
            $mock->shouldReceive('getChargeNames')->withAnyArgs()->andReturn(
                $this->getChargeNamesMockData()
            );
            $mock->shouldReceive('getOneDiscount')->withAnyArgs();
            $mock->shouldReceive('changeUserStatus')->withAnyArgs();
            $mock->shouldReceive('pay')->withAnyArgs()->andThrow(LogicException::class, '余额或信用额度不足');

            $mock->shouldReceive('pushUser')->withAnyArgs();
            $mock->shouldReceive('getVendorConfig')->withAnyArgs();
        });
        // mock Fei Shu 通知
        $this->mock(Feishu::class, function ($mock) {
            $mock->shouldReceive('sendNotifyText')->withAnyArgs();
        });

        // mock message service
        $this->mock('message_server', function ($mock) {
            $mock->shouldReceive('createMessage')->withAnyArgs()->andReturn([]);
        });
    }

    /**
     * 测试正常情况 - 出库单
     */
    public function testOutboundOrder(): void
    {
        Queue::fake();
        $order = factory(OutboundOrder::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
        ]);
        $manager = $order->getChargeManager();
        $manager->doChargeSuccess();
        Queue::assertPushedOn('compare-charge', CompareChargeJob::class);
    }
    /**
     * 测试正常情况 - 官方入库单
     */
    public function testOfficialInboundOrder(): void
    {
        Queue::fake();
        $order = factory(InboundOrder::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
            'is_official_shipper' => true,
            'entry_type' => $this->faker->randomElement([
                InboundOrder::TYPE_FULL,
                InboundOrder::TYPE_PARTLY,
            ]),
        ]);
        $order->setChargeType(InboundOrder::CHARGE_UNLOADING);
        $manager = $order->getChargeManager();
        $manager->doChargeSuccess();
        Queue::assertPushedOn('compare-charge', CompareChargeJob::class);
    }
    /**
     * 测试正常情况 - 三方入库单
     */
    public function testThirdInboundOrder(): void
    {
        Queue::fake();
        $order = factory(InboundOrder::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
            'is_official_shipper' => false,
            'entry_type' => $this->faker->randomElement([
                InboundOrder::TYPE_FULL,
                InboundOrder::TYPE_PARTLY,
            ]),
        ]);
        $order->setChargeType(InboundOrder::CHARGE_UNLOADING);
        $manager = $order->getChargeManager();
        $manager->doChargeSuccess();
        Queue::assertPushedOn('compare-charge', CompareChargeJob::class);
    }
    /**
     * 测试正常情况 - 退件订单
     */
    public function testReturnOrder(): void
    {
        Queue::fake();
        $order = factory(ReturnOrder::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
        ]);
        $manager = $order->getChargeManager();
        $manager->doChargeSuccess();
        Queue::assertPushedOn('compare-charge', CompareChargeJob::class);
    }
    /**
     * 测试正常情况 - 退仓订单
     */
    public function testReturnPlanEntry(): void
    {
        Queue::fake();
        $order = factory(ReturnPlanEntry::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
        ]);
        $manager = $order->getChargeManager();
        $manager->doChargeSuccess();
        Queue::assertPushedOn('compare-charge', CompareChargeJob::class);
    }
    /**
     * 测试正常情况 - 退仓错误订单
     */
    public function testReturnPlanEntryError(): void
    {
        Queue::fake();
        $order = factory(ReturnPlanEntryError::class)->create([
            'user_id' => 80000,
        ]);
        $manager = $order->getChargeManager();
        $manager->doChargeSuccess();
        Queue::assertPushedOn('compare-charge', CompareChargeJob::class);
    }
    /**
     * 测试比较Job运行
     */
    public function testJobRun(): void
    {
        $order = factory(OutboundOrder::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
        ]);
        $job = new CompareChargeJob(null);
        $code = $job->handle();
        $this->assertEquals(0, $code);
        $job = new CompareChargeJob($order);
        $code = $job->handle();
        $this->assertEquals(0, $code);
    }
}
