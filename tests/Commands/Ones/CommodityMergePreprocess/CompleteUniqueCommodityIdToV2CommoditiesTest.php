<?php

namespace Tests\Commands\Ones\CommodityMergePreprocess;

use App\BulkCommodity;
use App\Commodity;
use App\CommodityPlan;
use App\UniqueCommodity;
use App\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Database\Seeders\TestingSeeder;
use Tests\FeatureTestCase;

class CompleteUniqueCommodityIdToV2CommoditiesTest extends FeatureTestCase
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

//    public function testCompleteUniqueCommodityIdToV2Commodities()
//    {
//        // Insert test data into v2_commodities table
//        $commodities = factory(BulkCommodity::class, 10)->create([
//            'user_id' => $this->user->id
//        ]);
//
//        $deletedCommodities = factory(BulkCommodity::class, 10)->create([
//            'user_id' => $this->user->id
//        ]);
//
//        // Run the artisan command
//        $this->artisan('ones:commodityMergePreprocess:insert-unique-commodities')
//             ->expectsOutput('Unique commodities and corresponding plans have been inserted successfully.')
//             ->expectsOutput('No duplicate records found in unique_commodities.')
//             ->assertExitCode(0);
//
//        factory(CommodityPlan::class)->create([
//            'user_id' => $this->user->id,
//            'plan_type' => CommodityPlan::PLAN_TYPE_MODIFY,
//            'state' => CommodityPlan::STATE_PROCESSING,
//        ]);
//
//        factory(CommodityPlan::class)->create([
//            'user_id' => $this->user->id,
//            'plan_type' => CommodityPlan::PLAN_TYPE_DELETE,
//            'state' => CommodityPlan::STATE_PROCESSED,
//        ]);
//
//        // 一对一计划
//        $sku1 = 'SKU' . $this->user->id . '01';
//        $commodity1 = factory(Commodity::class)->create([
//            'user_id' => $this->user->id,
//            'SKU' => $sku1,
//        ]);
//        $commodity2 = factory(BulkCommodity::class)->create([
//            'user_id' => $this->user->id,
//            'SKU' => $sku1,
//        ]);
//        $uniqueCommodity1 = factory(UniqueCommodity::class)->create([
//            'user_id' => $this->user->id,
//            'SKU' => $sku1,
//            'barCode' => $commodity1->barCode,
//        ]);
//        factory(CommodityPlan::class)->create([
//            'from_commodity_id' => $commodity1->id,
//            'to_commodity_id' => $uniqueCommodity1->id,
//            'user_id' => $this->user->id,
//            'plan_type' => CommodityPlan::PLAN_TYPE_MERGE,
//            'state' => CommodityPlan::STATE_PROCESSED,
//        ]);
//        factory(CommodityPlan::class)->create([
//            'from_commodity_id' => $commodity2->id,
//            'to_commodity_id' => $uniqueCommodity1->id,
//            'user_id' => $this->user->id,
//            'plan_type' => CommodityPlan::PLAN_TYPE_MERGE,
//            'state' => CommodityPlan::STATE_PROCESSED,
//        ]);
//
//        // 一对多
//        $sku2 = 'SKU' . $this->user->id . '02';
//        $commodity3 = factory(Commodity::class)->create([
//            'user_id' => $this->user->id,
//            'SKU' => $sku2,
//        ]);
//        $commodity4 = factory(BulkCommodity::class)->create([
//            'user_id' => $this->user->id,
//            'SKU' => $sku2,
//        ]);
//        $commodity5 = factory(BulkCommodity::class)->create([
//            'user_id' => $this->user->id,
//            'SKU' => $sku2,
//        ]);
//        $commodity6 = factory(BulkCommodity::class)->create([
//            'user_id' => $this->user->id,
//            'SKU' => $sku2,
//        ]);
//        $uniqueCommodity2 = factory(UniqueCommodity::class)->create([
//            'user_id' => $this->user->id,
//            'SKU' => $sku2,
//            'barCode' => $commodity6->barCode,
//        ]);
//
//        factory(CommodityPlan::class)->create([
//            'from_commodity_id' => $commodity3->id,
//            'to_commodity_id' => $uniqueCommodity2->id,
//            'user_id' => $this->user->id,
//            'plan_type' => CommodityPlan::PLAN_TYPE_MERGE,
//            'state' => CommodityPlan::STATE_PROCESSED,
//        ]);
//        factory(CommodityPlan::class)->create([
//            'from_commodity_id' => $commodity4->id,
//            'to_commodity_id' => $uniqueCommodity2->id,
//            'user_id' => $this->user->id,
//            'plan_type' => CommodityPlan::PLAN_TYPE_MERGE,
//            'state' => CommodityPlan::STATE_PROCESSED,
//        ]);
//        factory(CommodityPlan::class)->create([
//            'from_commodity_id' => $commodity5->id,
//            'to_commodity_id' => $uniqueCommodity2->id,
//            'user_id' => $this->user->id,
//            'plan_type' => CommodityPlan::PLAN_TYPE_MERGE,
//            'state' => CommodityPlan::STATE_PROCESSED,
//        ]);
//
//        // Run the artisan command
//        $this->artisan('ones:commodityMergePreprocess:complete-uniqueCommodityId-to-v2Commodities')
//             ->expectsOutput('不存在有已处理、处理中、等待业务完成状态的处理计划 unique_commodity_id 为 null 的商品')
//             ->assertExitCode(0);
//
//        // 一对一计划
//        $this->assertEquals($uniqueCommodity1->id, $commodity1->refresh()->unique_commodity_id);
//        $this->assertEquals($uniqueCommodity1->id, $commodity2->refresh()->unique_commodity_id);
//
//        // 一对多
//        $this->assertEquals($uniqueCommodity2->id, $commodity3->refresh()->unique_commodity_id);
//        $this->assertEquals($uniqueCommodity2->id, $commodity4->refresh()->unique_commodity_id);
//        $this->assertEquals($uniqueCommodity2->id, $commodity5->refresh()->unique_commodity_id);
//        $this->assertEquals($uniqueCommodity2->id, $commodity6->refresh()->unique_commodity_id);
//
//        foreach ($deletedCommodities as $deletedCommodity) {
//            $deletedCommodity->refresh();
//            $this->assertNotNull($deletedCommodity->unique_commodity_id);
//        }
//
//        foreach ($commodities as $commodity) {
//            $commodity->refresh();
//            $this->assertNotNull($commodity->unique_commodity_id);
//        }
//    }
}
