<?php

namespace Tests\Unit\Controllers\Http\Controllers\Admin\CommodityMergePreprocess;

use App\AdminUser;
use App\BulkCommodity;
use App\Commodity;
use App\CommodityPlan;
use App\UniqueCommodity;
use App\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Support\Carbon;
use Lauthz\Facades\Enforcer;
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
//    public function testPendingCommoditiesSuccess()
//    {
//        // 创建 SKU 重复商品
//        $sku1 = 'SKU' . $this->user->id . '01';
//        factory(Commodity::class)->create([
//            'user_id' => $this->user->id,
//            'SKU' => $sku1,
//            'barCode' => $this->user->id . '01',
//        ]);
//
//        $bulkCommodity = factory(BulkCommodity::class)->create([
//            'user_id' => $this->user->id,
//            'SKU' => $sku1,
//        ]);
//
//        // 创建 SKU 不重复的商品
//        $sku2 = 'SKU' . $this->user->id . '02';
//        factory(BulkCommodity::class)->create([
//            'user_id' => $this->user->id,
//            'SKU' => $sku2,
//        ]);
//
//        // 创建重复但是已经创建处理计划的商品
//        $sku3 = 'SKU' . $this->user->id . '03';
//        $uniqueCommodity3 = factory(UniqueCommodity::class)->create([
//            'user_id' => $this->user->id,
//        ]);
//        $commodity3 = factory(Commodity::class)->create([
//            'user_id' => $this->user->id,
//            'SKU' => $sku3,
//            'barCode' => $this->user->id . '01',
//        ]);
//
//        $bulkCommodity3 = factory(BulkCommodity::class)->create([
//            'user_id' => $this->user->id,
//            'SKU' => $sku3,
//        ]);
//
//        factory(CommodityPlan::class)->create([
//            'from_commodity_id' => $commodity3->id,
//            'to_commodity_id' => $uniqueCommodity3->id,
//        ]);
//
//        factory(CommodityPlan::class)->create([
//            'from_commodity_id' => $bulkCommodity3->id,
//            'to_commodity_id' => $uniqueCommodity3->id,
//        ]);
//
//        // 创建 SKU 重复，没有处理计划，unique_commodity_id 为 null 的商品
//        $sku4 = 'SKU' . $this->user->id . '04';
//        $bulkCommodity4 = factory(BulkCommodity::class)->create([
//            'user_id' => $this->user->id,
//            'SKU' => $sku4,
//        ]);
//        $commodity4 = factory(Commodity::class)->create([
//            'user_id' => $this->user->id,
//            'SKU' => $sku4,
//        ]);
//
//        // 创建 SKU 重复，没有处理计划，unique_commodity_id 不为 null 的商品
//        $sku5 = 'SKU' . $this->user->id . '05';
//        $uniqueCommodity5 = factory(UniqueCommodity::class)->create([
//            'user_id' => $this->user->id,
//        ]);
//        $bulkCommodity5 = factory(BulkCommodity::class)->create([
//            'user_id' => $this->user->id,
//            'SKU' => $sku5,
//            'unique_commodity_id' => $uniqueCommodity5->id,
//        ]);
//        $commodity5 = factory(Commodity::class)->create([
//            'user_id' => $this->user->id,
//            'SKU' => $sku5,
//            'unique_commodity_id' => $uniqueCommodity5->id,
//        ]);
//
//        // 创建不同用户 SKU 重复的商品
//        $sku6 = 'SKU' . $this->user->id . '06';
//        $bulkCommodity6 = factory(BulkCommodity::class)->create([
//            'user_id' => $this->user->id,
//            'SKU' => $sku6,
//        ]);
//        $user6 = factory(User::class)->create();
//        $commodity6 = factory(Commodity::class)->create([
//            'user_id' => $user6->id,
//            'SKU' => $sku6,
//        ]);
//
//        // 创建不同用户 barCode 重复的商品
//        $barCode7 = 'barCode' . $this->user->id . '07';
//        $bulkCommodity7 = factory(BulkCommodity::class)->create([
//            'user_id' => $this->user->id,
//            'barCode' => $barCode7,
//        ]);
//        $user7 = factory(User::class)->create();
//        $commodity7 = factory(Commodity::class)->create([
//            'user_id' => $user7->id,
//            'barCode' => $barCode7,
//        ]);
//
//        $resposne = $this->adminSignIn()->get(route('admin.commodities-merge-preprocess.pending-commodities'));
//        $resposne->assertOk();
//
//        // SKU 重复的商品应该出现在查询结果
//        $resposne->assertSee($sku1);
//
//        // SKU 不重复的商品不应该出现在查询结果
//        $resposne->assertDontSee($sku2);
//
//        // 已创建计划的SKU重复商品不应出现在查询结果
//        $resposne->assertDontSee($sku3);
//
//        // 没有处理计划，unique_commodity_id 为 null 的商品应该出现在待处理列表
//        $resposne->assertSee($sku4);
//        $resposne->assertSee($bulkCommodity4->id);
//        $resposne->assertSee($commodity4->id);
//
//        // 查询单个 SKU
//        $resposne2 = $this->adminSignIn()->get(route('admin.commodities-merge-preprocess.pending-commodities', [
//            'barCode' =>  $sku4,
//        ]));
//        $resposne2->assertSee($sku4);
//
//        // 没有处理计划，unique_commodity_id 不为 null 的商品不应该出现在待处理列表
//        $resposne->assertDontSee($sku5);
//        $resposne->assertDontSee($bulkCommodity5->id);
//        $resposne->assertDontSee($commodity5->id);
//
//        // 不同用户 SKU 重复的商品应该出现在待处理列表
//        $resposne->assertSee($bulkCommodity6->SKU);
//        $resposne->assertSee($commodity6->barCode);
//
//        // 不同用户 barCode 重复的商品应该出现在待处理列表
//        $resposne->assertSee($bulkCommodity7->barCode);
//        $resposne->assertSee($commodity7->SKU);
//
//        // 测试查询条件
//        $resposne1 = $this->adminSignIn()->get(route('admin.commodities-merge-preprocess.pending-commodities', [
//            'barCode' =>  $bulkCommodity->barCode . ',' . $bulkCommodity->SKU,
//            'name' =>  $bulkCommodity->declareChineseName,
//            'categoryId' =>  $bulkCommodity->category_id,
//            'userId' =>  $this->user->id,
//        ]));
//
//        // SKU 重复的商品应该出现在查询结果
//        $resposne1->assertSee($sku1);
//
//        // SKU 不重复的商品不应该出现在查询结果
//        $resposne1->assertDontSee($sku2);
//    }

    /**
     * 创建产品处理计划 - 失败
     * @test
     * @group Unit/Controllers
     */
    public function testStoreCommodityPlanNotSuperAdminFail()
    {
        $adminUser = AdminUser::query()->find(2);
        Enforcer::addPermissionForUser(
            $adminUser->id,
            '2',
            'admin.commodities-merge-preprocess.commodity-plans.store',
            'r.admin_rule.password_verify == 1',
            'allow'
        );
        $resposne = $this->adminSignIn($adminUser)->post(route('admin.commodities-merge-preprocess.commodity-plans.store'));

        $resposne->assertStatus(422);
        $resposne->assertExactJson([
            'message' => '该功能已停用',
            'code' => 422,
        ]);
    }

    /**
     * 创建产品处理计划 - 未登录用户
     * @test
     * @group Unit/Controllers
     */
    public function testStoreCommodityPlanNotLoginFail()
    {
        $resposne = $this->post(route('admin.commodities-merge-preprocess.commodity-plans.store'));
        $resposne->assertStatus(422);
        $resposne->assertExactJson([
            'message' => '该功能已停用',
            'code' => 422,
        ]);
    }

    /**
     * pendingCommodities - 待处理商品 - 成功
     * @test
     * @group Unit/Controllers
     */
//    public function testPendingCommoditiesNotSuperAdminFail()
//    {
//        $adminUser = AdminUser::query()->find(2);
//        Enforcer::addPermissionForUser(
//            $adminUser->id,
//            '2',
//            'admin.commodities-merge-preprocess.pending-commodities',
//            'r.admin_rule.password_verify == 1',
//            'allow'
//        );
//        $resposne = $this->adminSignIn($adminUser)->get(route('admin.commodities-merge-preprocess.pending-commodities'));
//
//        $resposne->assertStatus(200);
//    }
}
