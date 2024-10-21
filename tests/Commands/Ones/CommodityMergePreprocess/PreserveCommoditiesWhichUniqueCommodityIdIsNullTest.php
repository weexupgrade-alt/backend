<?php

namespace Tests\Commands\Ones\CommodityMergePreprocess;

use App\BulkCommodity;
use App\Commodity;
use App\CommodityPlan;
use App\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Database\Seeders\TestingSeeder;
use Illuminate\Support\Facades\DB;
use Tests\FeatureTestCase;

class PreserveCommoditiesWhichUniqueCommodityIdIsNullTest extends FeatureTestCase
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

//    public function testPreserveCommoditiesWhichUniqueCommodityIdIsNullSuccess()
//    {
//        $usersCommodities = [];
//        for ($i = 0; $i < 10; $i++) {
//            $user = factory(User::class)->create([
//                'state' => 'disabled'
//            ]);
//
//            for ($j = 0; $j < 10; $j++) {
//                if (0 == $j % 2) {
//                    $commodity = factory(Commodity::class)->create([
//                        'user_id' => $user->id,
//                        'barCode' => $this->faker()->numerify('###########'),
//                    ]);
//                    $usersCommodities[$user->id]['commodities'][] = $commodity;
//                } else {
//                    $bulkCommodity = factory(BulkCommodity::class)->create([
//                        'user_id' => $user->id,
//                        'barCode' => $this->faker()->numerify('###########'),
//                    ]);
//                    $usersCommodities[$user->id]['bulkCommodities'][] = $bulkCommodity;
//                }
//            }
//        }
//
//        $this->artisan('ones:commodityMergePreprocess:preserve-commodities-which-unique-commodity-id-is-null --save=1')
//             ->expectsOutput('所有符合条件的产品已创建保留计划')
//             ->assertExitCode(0);
//
//        foreach ($usersCommodities as $key => $userCommoditeis) {
//            foreach ($userCommoditeis['commodities'] as $commodity) {
//                $this->assertNotNull($commodity->refresh()->unique_commodity_id);
//                $this->assertEquals(1, CommodityPlan::query()
//                    ->where('from_commodity_id', $commodity->id)
//                    ->where('state', CommodityPlan::STATE_PROCESSED)
//                    ->where('plan_type', CommodityPlan::PLAN_TYPE_PRESERVE)
//                    ->count());
//            }
//        }
//
//        $this->assertEquals(0, DB::table('v2_commodities')
//            ->whereNull('unique_commodity_id')
//            ->count());
//    }
}
