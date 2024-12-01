<?php

namespace Tests\Commands\Ones\CommodityMergePreprocess;

use App\CommodityPlan;
use App\UniqueCommodity;
use App\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Database\Seeders\TestingSeeder;
use Illuminate\Support\Facades\DB;
use Tests\FeatureTestCase;

class PreserveDeletedCommoditiesWhichUniqueCommodityIdIsNullTest extends FeatureTestCase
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
//               'state' => 'disabled'
//            ]);
//
//            for ($j = 0; $j < 10; $j++) {
//                if (0 == $j % 2) {
//                    $commodity = DB::table('v2_commodities')->insertGetId([
//                        'data_type' => 'commodity',
//                        'SKU' => 'SKU-' . $i . $j,
//                        'barCode' => 'barCode-' . $i . $j,
//                        'declareEnglishName' => 'SKU-' . $i . $j,
//                        'declareChineseName' => 'SKU-' . $i . $j,
//                        'description' => 'SKU-' . $i . $j,
//                        'declareValue' => 100,
//                        'weight' => 100,
//                        'length' => 100,
//                        'width' => 100,
//                        'height' => 100,
//                        'platformSKU' => 'SKU-' . $i . $j,
//                        'hsCode' => 'code',
//                        'provenance' => 'x',
//                        'hasBattery' => false,
//                        'state' => "enabled",
//                        'image' => "",
//                        'url' => "",
//                        'category_id' => config('commodity_categories')[0]['id'],
//                        'sorting_count' => 10,
//                        'created_at' => Carbon::now(),
//                        'updated_at' => Carbon::now(),
//                        'deleted_at' => Carbon::now(),
//                        'lower_than' => 10,
//                        'shopify_id' => 'y',
//                        'user_id' => $user->id,
//                    ]);
//
//                    $usersCommodities[$user->id]['commodities'][] = $commodity;
//                } else {
//                    $bulkCommodity = DB::table('v2_commodities')->insertGetId([
//                        'data_type' => 'bulk_commodity',
//                        'SKU' => 'SKU-' . $i . $j,
//                        'barCode' => 'barCode-' . $i . $j,
//                        'declareEnglishName' => 'SKU-' . $i . $j,
//                        'declareChineseName' => 'SKU-' . $i . $j,
//                        'description' => 'SKU-' . $i . $j,
//                        'declareValue' => 100,
//                        'weight' => 100,
//                        'length' => 100,
//                        'width' => 100,
//                        'height' => 100,
//                        'platformSKU' => 'SKU-' . $i . $j,
//                        'hsCode' => 'code',
//                        'provenance' => 'x',
//                        'hasBattery' => false,
//                        'state' => "enabled",
//                        'image' => "",
//                        'url' => "",
//                        'category_id' => config('commodity_categories')[0]['id'],
//                        'sorting_count' => 10,
//                        'created_at' => Carbon::now(),
//                        'updated_at' => Carbon::now(),
//                        'deleted_at' => Carbon::now(),
//                        'lower_than' => 10,
//                        'shopify_id' => 'y',
//                        'user_id' => $user->id,
//                    ]);
//                    $usersCommodities[$user->id]['bulkCommodities'][] = $bulkCommodity;
//                }
//            }
//        }
//
//        $this->artisan('ones:commodityMergePreprocess:preserve-deleted-commodities-which-unique-commodity-id-is-null --save=1')
//            ->expectsOutput('所有符合条件的产品已创建保留计划')
//            ->assertExitCode(0);
//
//        foreach ($usersCommodities as $key => $userCommoditeis) {
//            foreach ($userCommoditeis['commodities'] as $commodity) {
//                $this->assertEquals(1, CommodityPlan::query()
//                   ->where('from_commodity_id', $commodity)
//                   ->where('state', CommodityPlan::STATE_PROCESSED)
//                   ->where('plan_type', CommodityPlan::PLAN_TYPE_PRESERVE)
//                   ->count());
//
//                 $this->assertEquals(1, UniqueCommodity::query()
//                    ->withTrashed()
//                    ->where('id', $commodity)
//                    ->whereNotNull('deleted_at')
//                    ->count());
//            }
//
//            foreach ($userCommoditeis['bulkCommodities'] as $bulkCommodity) {
//                $this->assertEquals(1, CommodityPlan::query()
//                    ->where('from_commodity_id', $bulkCommodity)
//                    ->where('state', CommodityPlan::STATE_PROCESSED)
//                    ->where('plan_type', CommodityPlan::PLAN_TYPE_PRESERVE)
//                    ->count());
//                 $this->assertEquals(1, UniqueCommodity::query()
//                    ->withTrashed()
//                    ->where('id', $bulkCommodity)
//                    ->whereNotNull('deleted_at')
//                    ->count());
//            }
//        }
//
//        $this->assertEquals(0, DB::table('v2_commodities')
//           ->whereNull('unique_commodity_id')
//           ->count());
//    }
}
