<?php

namespace Tests\Unit\Controllers\Http\Controllers\Admin\CommodityMergePreprocess;

use App\BulkCommodity;
use App\Commodity;
use App\CommodityPlan;
use App\UniqueCommodity;
use App\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Support\Carbon;
use Tests\FeatureTestCase;

class PendingCommoditiesTest extends FeatureTestCase
{
    protected $user;

    public function setUp(): void
    {
        parent::setUp();

        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->user = User::query()->first();
        $this->mockUserPanel([]);

        // 将当前时间设置为下午 2 点
        $desiredTime = Carbon::create(2024, 8, 1, 14, 0, 0);
        Carbon::setTestNow($desiredTime);
    }

    public function tearDown(): void
    {
        // 恢复真实时间
        Carbon::setTestNow();
        parent::tearDown();
    }

    /**
     * pendingCommodities - 待处理商品 - 成功
     * @test
     * @group Unit/Controllers
     */
    public function testPendingCommoditiesSuccess()
    {
        // 创建 SKU 重复商品
        $sku1 = 'SKU' . $this->user->id . '01';
        factory(Commodity::class)->create([
            'user_id' => $this->user->id,
            'SKU' => $sku1,
            'barCode' => $this->user->id . '01',
        ]);

        $bulkCommodity = factory(BulkCommodity::class)->create([
            'user_id' => $this->user->id,
            'SKU' => $sku1,
        ]);

        // 创建 SKU 不重复的商品
        $sku2 = 'SKU' . $this->user->id . '02';
        factory(BulkCommodity::class)->create([
            'user_id' => $this->user->id,
            'SKU' => $sku2,
        ]);

        // 创建重复但是已经创建处理计划的商品
        $sku3 = 'SKU' . $this->user->id . '03';
        $uniqueCommodity3 = factory(UniqueCommodity::class)->create();
        $commodity3 = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
            'SKU' => $sku3,
            'barCode' => $this->user->id . '01',
        ]);

        $bulkCommodity3 = factory(BulkCommodity::class)->create([
            'user_id' => $this->user->id,
            'SKU' => $sku3,
        ]);

        factory(CommodityPlan::class)->create([
            'from_commodity_id' => $commodity3->id,
            'to_commodity_id' => $uniqueCommodity3->id,
        ]);

        factory(CommodityPlan::class)->create([
            'from_commodity_id' => $bulkCommodity3->id,
            'to_commodity_id' => $uniqueCommodity3->id,
        ]);
        $resposne = $this->adminSignIn()->get(route('admin.commodities-merge-preprocess.pending-commodities'));
        $resposne->assertOk();

        // SKU 重复的商品应该出现在查询结果
        $resposne->assertSee($sku1);

        // SKU 不重复的商品不应该出现在查询结果
        $resposne->assertDontSee($sku2);

        // 已创建计划的SKU重复商品不应出现在查询结果
        $resposne->assertDontSee($sku3);

        // 测试查询条件
        $resposne1 = $this->adminSignIn()->get(route('admin.commodities-merge-preprocess.pending-commodities', [
            'barCode' =>  $bulkCommodity->barCode . ',' . $bulkCommodity->SKU,
            'name' =>  $bulkCommodity->declareChineseName,
            'categoryId' =>  $bulkCommodity->category_id,
            'userId' =>  $this->user->id,
        ]));

        // SKU 重复的商品应该出现在查询结果
        $resposne1->assertSee($sku1);

        // SKU 不重复的商品不应该出现在查询结果
        $resposne1->assertDontSee($sku2);
    }
}
