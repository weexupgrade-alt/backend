<?php

namespace Tests\Commands\Ones\CommodityMergePreprocess;

use App\BulkCommodity;
use App\Commodity;
use App\CommodityPlan;
use App\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Database\Seeders\TestingSeeder;
use Tests\FeatureTestCase;

class ConfirmDraftDeletePlansTest extends FeatureTestCase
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

//    public function testConfirmDraftDeletePlansSuccess()
//    {
//        $plans = [];
//        for ($i = 0; $i < 10; $i++) {
//            if (0 == $i % 2) {
//                $userState = 'disabled';
//            } else {
//                $userState = 'enabled';
//            }
//            $user = factory(User::class)->create([
//                'state' => $userState
//            ]);
//
//            for ($j = 0; $j < 10; $j++) {
//                if (0 == $j % 2) {
//                    $commodity = factory(Commodity::class)->create([
//                        'user_id' => $user->id,
//                    ]);
//                } else {
//                    $commodity = factory(BulkCommodity::class)->create([
//                        'user_id' => $user->id,
//                    ]);
//                }
//
//                // 创建删除计划
//                $plan = factory(CommodityPlan::class)->create([
//                    'user_id' => $user->id,
//                    'from_commodity_id' => $commodity->id,
//                    'to_commodity_id' => $commodity->id,
//                    'plan_type' => CommodityPlan::PLAN_TYPE_DELETE,
//                    'state' => CommodityPlan::STATE_DRAFT
//                ]);
//
//                $plans[] = $plan;
//            }
//        }
//
//        $this->artisan('ones:commodityMergePreprocess:confirm-draft-plans --save=1')
//             ->expectsOutput('所有草稿状态的处理计划确认完成')
//             ->assertExitCode(0);
//
//        foreach ($plans as $plan) {
//            $plan->refresh();
//            // 断言计划已完成
//            $this->assertEquals(CommodityPlan::STATE_PROCESSED, $plan->state);
//
//            // 断言来源产品在唯一产品表
//            $this->assertNotNull($plan->fromCommodity->deleted_at);
//            $this->assertNotNull($plan->fromCommodity->unique_commodity_id);
//            $this->assertNotNull($plan->toCommodity->deleted_at);
//        }
//    }
}
