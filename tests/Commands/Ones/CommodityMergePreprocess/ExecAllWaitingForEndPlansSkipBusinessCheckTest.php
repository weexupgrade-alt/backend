<?php

namespace Tests\Commands\Ones\CommodityMergePreprocess;

use App\Commodity;
use App\CommodityPlan;
use App\OrderItem;
use App\OutboundOrder;
use App\User;
use App\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Database\Seeders\TestingSeeder;
use Tests\FeatureTestCase;

class ExecAllWaitingForEndPlansSkipBusinessCheckTest extends FeatureTestCase
{
    use RefreshDatabase;

    private $user = null;

    public function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate');
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
        $user = User::query()->first();
        $this->user = $user;
    }

//    public function testExecAllWaitingForEndPlansSkipBusinessCheckSuccess()
//    {
//        $plans = [];
//        $orders = [];
//        $warehouse = Warehouse::query()->first();
//        for ($i = 0; $i < 10; $i++) {
//            $user = factory(User::class)->create([
//                'state' => 'disabled',
//                'default_warehouse' => $warehouse->id,
//            ]);
//
//            for ($j = 0; $j < 10; $j++) {
//                $commodity = factory(Commodity::class)->create([
//                    'user_id' => $user->id,
//                ]);
//
//                // 创建未完成的业务
//                $outboundOrder = factory(OutboundOrder::class)->create([
//                    'user_id' => $user->id,
//                    'warehouse_id' => $user->default_warehouse,
//                    'state' => OutboundOrder::STATE_DRAFT,
//                ]);
//
//                factory(OrderItem::class)->create([
//                    'orderable_id' => $outboundOrder->id,
//                    'commodity_id' => $commodity->id,
//                    'count' => 10,
//                ]);
//                $orders[] = $outboundOrder->id;
//
//                // 创建计划
//                $plan = factory(CommodityPlan::class)->create([
//                    'user_id' => $user->id,
//                    'from_commodity_id' => $commodity->id,
//                    'to_commodity_id' => $commodity->id,
//                    'plan_type' => CommodityPlan::PLAN_TYPE_DELETE,
//                    'state' => CommodityPlan::STATE_WAITING_FOR_BUSINESS_END
//                ]);
//                $plans[] = $plan;
//            }
//        }
//
//        $this->artisan('ones:commodityMergePreprocess:exec-all-waiting-for-end-plans-skip-busines-check --save=1')
//             ->expectsOutput('开始统计未完成的业务')
//             ->expectsOutput('未完成的业务统计完成')
//             ->expectsOutput('所有未完成的处理计划执行完成')
//             ->assertExitCode(0);
//
//        foreach ($plans as $plan) {
//            $plan->refresh();
//            // 断言计划已完成
//            $this->assertEquals(CommodityPlan::STATE_PROCESSED, $plan->state);
//        }
//    }
}
