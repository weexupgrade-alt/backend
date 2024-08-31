<?php

namespace Tests\Unit\Controllers\Http\Controllers\Admin\CommodityMergePreprocess;

use App\BulkCommodity;
use App\Commodity;
use App\CommodityPlan;
use App\Models\WarehouseStorageTask;
use App\UniqueCommodity;
use App\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Support\Carbon;
use Tests\FeatureTestCase;

class StoreCommodityPlanTest extends FeatureTestCase
{
    protected $user;

    // public function setUp(): void
    // {
    //     parent::setUp();

    //     parent::setUp();
    //     $this->seed(TestingSeeder::class);
    //     $this->user = User::query()->first();
    //     $this->mockUserPanel([]);

    //     // 将当前时间设置为下午 2 点
    //     $desiredTime = Carbon::create(2024, 8, 1, 14, 0, 0);
    //     Carbon::setTestNow($desiredTime);
    // }

    // public function tearDown(): void
    // {
    //     // 恢复真实时间
    //     Carbon::setTestNow();
    //     parent::tearDown();
    // }

    // /**
    //  * storeCommodityPlanMergeType - 创建「合并」类型产品处理计划 - 尺寸、重量有变化 - 成功
    //  * @test
    //  * @group Unit/Controllers
    //  */
    // public function testStoreCommodityPlanMergeTypeSuccess()
    // {
    //     // 创建 SKU 重复产品
    //     $sku1 = 'SKU' . $this->user->id . '01';
    //     $commodity = factory(Commodity::class)->create([
    //         'user_id' => $this->user->id,
    //         'SKU' => $sku1,
    //         'barCode' => $this->user->id . '01',
    //     ]);

    //     $bulkCommodity = factory(BulkCommodity::class)->create([
    //         'user_id' => $this->user->id,
    //         'SKU' => $sku1,
    //     ]);

    //     // 创建一个 SKU1 的已删除的唯一产品，不会提示 SKU、barCode 重复
    //     factory(UniqueCommodity::class)->create([
    //         'SKU' => $sku1,
    //         'barCode' => $commodity->barCode,
    //         'deleted_at' => now(),
    //     ]);

    //     $formData = [
    //         'fromCommodityIds' => [
    //             $commodity->id,
    //             $bulkCommodity->id,
    //         ],
    //         'userId' => $this->user->id,
    //         'planType' => CommodityPlan::PLAN_TYPE_MERGE,
    //         'toCommodity' => [
    //             "SKU" => $sku1,
    //             "barCode" => $commodity->barCode,
    //             'declareEnglishName' => $this->faker->realText(20),
    //             'declareChineseName' => $this->faker->realText(20),
    //             'description' => $this->faker->realText(20),
    //             'declareValue' => $this->faker->numerify('##'),
    //             'weight' => $this->faker->numberBetween(1, 100),
    //             'length' => $this->faker->numberBetween(1, 100),
    //             'width' => $this->faker->numberBetween(1, 1000),
    //             'height' => $this->faker->numberBetween(1, 1000),
    //             'platformSKU' => $this->faker->numberBetween(1, 1000),
    //             'hsCode' => $this->faker->numberBetween(1, 1000),
    //             'provenance' => $this->faker->numberBetween(1, 1000),
    //             'hasBattery' => $this->faker->boolean(),
    //             'state' => 'enabled',
    //             'image' => 'image',
    //             'url' => 'url',
    //             'category_id' => $this->faker->numberBetween(1, 100),
    //             'sorting_count' => $this->faker->numberBetween(1, 100),
    //             'deprecated_storage_count' => $this->faker->numberBetween(1, 100),
    //             'lower_than' => $this->faker->numberBetween(1, 100),
    //             'return_scan' => $this->faker->numberBetween(1, 100),
    //             'shopify_id' => $this->faker->numberBetween(1, 100),
    //             'merged_at' => now(),
    //             'merged_commodity_id' => $this->faker->numberBetween(1, 100),
    //         ],
    //     ];
    //     $resposne = $this->adminSignIn()->post(route('admin.commodities-merge-preprocess.commodity-plans.store', $formData));
    //     $resposne->assertOk();

    //     // 断言是否生成「产品处理计划」
    //     $this->assertEquals(1, CommodityPlan::query()->where([
    //         'from_SKU' => $commodity->SKU,
    //         'from_barCode' => $commodity->barCode,
    //         'user_id' => $this->user->id,
    //         'plan_type' => CommodityPlan::PLAN_TYPE_MERGE,
    //         'state' => CommodityPlan::STATE_DRAFT,
    //     ])->count());

    //     $this->assertEquals(1, CommodityPlan::query()->where([
    //         'from_SKU' => $bulkCommodity->SKU,
    //         'from_barCode' => $bulkCommodity->barCode,
    //         'user_id' => $this->user->id,
    //         'plan_type' => CommodityPlan::PLAN_TYPE_MERGE,
    //         'state' => CommodityPlan::STATE_DRAFT,
    //     ])->count());

    //     // 断言是否生成「唯一产品」
    //     $this->assertEquals(1, UniqueCommodity::query()->where([
    //         'user_id' => $this->user->id,
    //         'SKU' => $formData['toCommodity']['SKU'],
    //         'barCode' => $formData['toCommodity']['barCode'],
    //         'platformSKUs' => $commodity->SKU . ',' . $bulkCommodity->SKU,
    //         'need_measure' => true,
    //     ])->count());
    // }

    // /**
    //  * storeCommodityPlanMergeType - 创建「合并」类型产品处理计划 - 成功
    //  * @test
    //  * @group Unit/Controllers
    //  */
    // public function testStoreCommodityPlanMergeTypeMuiltBulkSuccess()
    // {
    //     // 创建 SKU 重复产品
    //     $sku1 = 'SKU' . $this->user->id . '01';
    //     $bulkCommodity = factory(BulkCommodity::class)->create([
    //         'user_id' => $this->user->id,
    //         'SKU' => $sku1,
    //     ]);

    //     $bulkCommodity1 = factory(BulkCommodity::class)->create([
    //         'user_id' => $this->user->id,
    //         'SKU' => $sku1,
    //     ]);
    //     $bulkCommodity1->addWarehouseMountedCount(10, $this->user->default_warehouse);

    //     $resposne = $this->adminSignIn()->post(route('admin.commodities-merge-preprocess.commodity-plans.store', [
    //         'fromCommodityIds' => [
    //             $bulkCommodity->id,
    //             $bulkCommodity1->id,
    //         ],
    //         'userId' => $this->user->id,
    //         'planType' => CommodityPlan::PLAN_TYPE_MERGE,
    //         'toCommodity' => [
    //             "SKU" => $this->faker->regexify('/^\w{5}\d{2}(\_-){2}$/'),
    //             "barCode" => $this->faker->regexify('/^\w{5}\d{2}(\_-){2}$/'),
    //             'declareEnglishName' => $this->faker->realText(20),
    //             'declareChineseName' => $this->faker->realText(20),
    //             'description' => $this->faker->realText(20),
    //             'declareValue' => $this->faker->numerify('##'),
    //             'weight' => $this->faker->numberBetween(1, 100),
    //             'length' => $this->faker->numberBetween(1, 100),
    //             'width' => $this->faker->numberBetween(1, 1000),
    //             'height' => $this->faker->numberBetween(1, 1000),
    //             'platformSKU' => $this->faker->numberBetween(1, 1000),
    //             'hsCode' => $this->faker->numberBetween(1, 1000),
    //             'provenance' => $this->faker->numberBetween(1, 1000),
    //             'hasBattery' => $this->faker->boolean(),
    //             'state' => 'enabled',
    //             'image' => config('filesystems.disks.oss.domains') . '/image',
    //             'url' => 'url',
    //             'category_id' => $this->faker->numberBetween(1, 100),
    //             'sorting_count' => $this->faker->numberBetween(1, 100),
    //             'deprecated_storage_count' => $this->faker->numberBetween(1, 100),
    //             'lower_than' => $this->faker->numberBetween(1, 100),
    //             'return_scan' => $this->faker->numberBetween(1, 100),
    //             'shopify_id' => $this->faker->numberBetween(1, 100),
    //             'merged_at' => now(),
    //             'merged_commodity_id' => $this->faker->numberBetween(1, 100),
    //         ],
    //     ]));
    //     $resposne->assertOk();

    //     // 断言是否生成「产品处理计划」
    //     $this->assertEquals(1, CommodityPlan::query()->where([
    //         'from_SKU' => $bulkCommodity1->SKU,
    //         'from_barCode' => $bulkCommodity1->barCode,
    //         'user_id' => $this->user->id,
    //         'plan_type' => CommodityPlan::PLAN_TYPE_MERGE,
    //         'state' => CommodityPlan::STATE_DRAFT,
    //     ])->count());

    //     $this->assertEquals(1, CommodityPlan::query()->where([
    //         'from_SKU' => $bulkCommodity->SKU,
    //         'from_barCode' => $bulkCommodity->barCode,
    //         'user_id' => $this->user->id,
    //         'plan_type' => CommodityPlan::PLAN_TYPE_MERGE,
    //         'state' => CommodityPlan::STATE_DRAFT,
    //     ])->count());

    //     // 断言是否生成「唯一产品」
    //     $this->assertEquals(1, UniqueCommodity::query()->where([
    //         'user_id' => $this->user->id,
    //         'platformSKUs' => $bulkCommodity->SKU . ',' . $bulkCommodity1->SKU,
    //         'platformBarCodes' => $bulkCommodity->barCode . ',' . $bulkCommodity1->barCode,
    //         'barCode' => $bulkCommodity1->barCode,
    //     ])->count());
    // }

    // /**
    //  * storeCommodityPlanModifyType - 创建「修改」类型产品处理计划 - 成功
    //  * @test
    //  * @group Unit/Controllers
    //  */
    // public function testStoreCommodityPlanModifyTypeSuccess()
    // {
    //     // 创建 SKU 重复产品
    //     $sku1 = 'SKU' . $this->user->id . '01';
    //     $commodity = factory(Commodity::class)->create([
    //         'user_id' => $this->user->id,
    //         'SKU' => $sku1,
    //         'barCode' => $this->user->id . '01',
    //     ]);

    //     factory(BulkCommodity::class)->create([
    //         'user_id' => $this->user->id,
    //         'SKU' => $sku1,
    //     ]);

    //     // 修改其中一个
    //     $resposne = $this->adminSignIn()->post(route('admin.commodities-merge-preprocess.commodity-plans.store', [
    //         'fromCommodityIds' => [
    //             $commodity->id
    //         ],
    //         'userId' => $this->user->id,
    //         'planType' => CommodityPlan::PLAN_TYPE_MODIFY,
    //         'toCommodity' => [
    //             "SKU" => $this->faker->regexify('/^\w{5}\d{2}(\_-){2}$/'),
    //             "barCode" => $this->faker->regexify('/^\w{5}\d{2}(\_-){2}$/'),
    //             'declareEnglishName' => $this->faker->realText(20),
    //             'declareChineseName' => $this->faker->realText(20),
    //             'description' => $this->faker->realText(20),
    //             'declareValue' => $this->faker->numerify('##'),
    //             'weight' => $this->faker->numberBetween(1, 100),
    //             'length' => $this->faker->numberBetween(1, 100),
    //             'width' => $this->faker->numberBetween(1, 1000),
    //             'height' => $this->faker->numberBetween(1, 1000),
    //             'platformSKU' => $this->faker->numberBetween(1, 1000),
    //             'hsCode' => $this->faker->numberBetween(1, 1000),
    //             'provenance' => $this->faker->numberBetween(1, 1000),
    //             'hasBattery' => $this->faker->boolean(),
    //             'state' => 'enabled',
    //             'image' => 'image',
    //             'url' => 'url',
    //             'category_id' => $this->faker->numberBetween(1, 100),
    //             'sorting_count' => $this->faker->numberBetween(1, 100),
    //             'deprecated_storage_count' => $this->faker->numberBetween(1, 100),
    //             'lower_than' => $this->faker->numberBetween(1, 100),
    //             'return_scan' => $this->faker->numberBetween(1, 100),
    //             'shopify_id' => $this->faker->numberBetween(1, 100),
    //             'merged_at' => now(),
    //             'merged_commodity_id' => $this->faker->numberBetween(1, 100),
    //         ],
    //     ]));
    //     $resposne->assertOk();

    //     // 断言是否生成「产品处理计划」
    //     $this->assertEquals(1, CommodityPlan::query()->where([
    //         'user_id' => $this->user->id,
    //         'plan_type' => CommodityPlan::PLAN_TYPE_MODIFY,
    //         'state' => CommodityPlan::STATE_DRAFT,
    //     ])->count());

    //     // 断言是否生成「唯一产品」
    //     $this->assertEquals(1, UniqueCommodity::query()->where([
    //         'user_id' => $this->user->id,
    //         'platformSKUs' => $commodity->SKU,
    //     ])->count());
    // }

    // /**
    //  * storeCommodityPlanPreserveType - 创建「保留」类型产品处理计划 - 成功
    //  * @test
    //  * @group Unit/Controllers
    //  */
    // public function testStoreCommodityPlanPreserveTypeSuccess()
    // {
    //     // 创建 SKU 重复产品
    //     $sku1 = 'SKU' . $this->user->id . '01';
    //     $commodity = factory(Commodity::class)->create([
    //         'user_id' => $this->user->id,
    //         'SKU' => $sku1,
    //         'barCode' => $this->user->id . '01',
    //     ]);

    //     // 保留产品
    //     $resposne = $this->adminSignIn()->post(route('admin.commodities-merge-preprocess.commodity-plans.store', [
    //         'fromCommodityIds' => [
    //             $commodity->id
    //         ],
    //         'userId' => $this->user->id,
    //         'planType' => CommodityPlan::PLAN_TYPE_PRESERVE,
    //         'toCommodity' => $commodity->toArray(),
    //     ]));
    //     $resposne->assertOk();

    //     // 断言是否生成「产品处理计划」
    //     $this->assertEquals(1, CommodityPlan::query()->where([
    //         'user_id' => $this->user->id,
    //         'plan_type' => CommodityPlan::PLAN_TYPE_PRESERVE,
    //         'state' => CommodityPlan::STATE_DRAFT,
    //     ])->count());

    //     // 断言是否生成「唯一产品」
    //     $this->assertEquals(1, UniqueCommodity::query()->where([
    //         'user_id' => $this->user->id,
    //         'platformSKUs' => $commodity->SKU,
    //     ])->count());
    // }

    // /**
    //  * storeCommodityPlanDeleteType - 创建「删除」类型产品处理计划 - 成功
    //  * @test
    //  * @group Unit/Controllers
    //  */
    // public function testStoreCommodityPlanDeleteTypeSuccess()
    // {
    //     // 创建 SKU 重复产品
    //     $sku1 = 'SKU' . $this->user->id . '01';
    //     $commodity = factory(Commodity::class)->create([
    //         'user_id' => $this->user->id,
    //         'SKU' => $sku1,
    //         'barCode' => $this->user->id . '01',
    //     ]);

    //     // 删除产品
    //     $resposne = $this->adminSignIn()->post(route('admin.commodities-merge-preprocess.commodity-plans.store', [
    //         'fromCommodityIds' => [
    //             $commodity->id
    //         ],
    //         'userId' => $this->user->id,
    //         'planType' => CommodityPlan::PLAN_TYPE_DELETE,
    //     ]));
    //     $resposne->assertOk();

    //     // 断言是否生成「产品处理计划」
    //     $this->assertEquals(1, CommodityPlan::query()->where([
    //         'user_id' => $this->user->id,
    //         'from_commodity_id' => $commodity->id,
    //         'to_commodity_id' => $commodity->id,
    //         'plan_type' => CommodityPlan::PLAN_TYPE_DELETE,
    //         'state' => CommodityPlan::STATE_DRAFT,
    //     ])->count());
    // }

    // /**
    //  * storeCommodityPlanDeleteType - 创建产品处理计划 - 失败
    //  * @test
    //  * @group Unit/Controllers
    //  */
    // public function testStoreCommodityPlanFail()
    // {
    //     $sku1 = 'SKU' . $this->user->id . '01';
    //     $commodity = factory(Commodity::class)->create([
    //         'user_id' => $this->user->id,
    //         'SKU' => $sku1,
    //         'barCode' => $this->user->id . '01',
    //     ]);

    //     $commodity1 = factory(Commodity::class)->create([
    //         'user_id' => 89999,
    //         'SKU' => $sku1 . '-1',
    //         'barCode' => $this->user->id . '01',
    //     ]);

    //     // 提交两个SKU
    //     $resposne = $this->adminSignIn()->post(route('admin.commodities-merge-preprocess.commodity-plans.store', [
    //         'fromCommodityIds' => [
    //             $commodity->id,
    //             $commodity1->id
    //         ],
    //         'userId' => 89999,
    //         'planType' => CommodityPlan::PLAN_TYPE_MERGE,
    //     ]));
    //     $resposne->assertExactJson([
    //         'message' => '来源产品 - 只能包含一个 SKU',
    //         'code' => 400,
    //     ]);

    //     // 提交两个小包产品
    //     $commodity1->SKU = $sku1;
    //     $commodity1->save();
    //     $resposne = $this->adminSignIn()->post(route('admin.commodities-merge-preprocess.commodity-plans.store', [
    //         'fromCommodityIds' => [
    //             $commodity->id,
    //             $commodity1->id
    //         ],
    //         'userId' => 89999,
    //         'planType' => CommodityPlan::PLAN_TYPE_MERGE,
    //     ]));
    //     $resposne->assertExactJson([
    //         'message' => '来源产品 - 创建计划时只能提交 1 个小包产品',
    //         'code' => 400,
    //     ]);

    //     // 产品不属于当前客户
    //     $resposne = $this->adminSignIn()->post(route('admin.commodities-merge-preprocess.commodity-plans.store', [
    //         'fromCommodityIds' => [
    //             $commodity->id
    //         ],
    //         'userId' => 89999,
    //         'planType' => CommodityPlan::PLAN_TYPE_DELETE,
    //     ]));

    //     $resposne->assertExactJson([
    //         'message' => '来源产品 - ' . $commodity->SKU . ' - 不属于客户 - 89999',
    //         'code' => 400,
    //     ]);

    //     // 创建有业务的产品
    //     $commodity->user_id = $this->user->id;
    //     $commodity->save();
    //     factory(WarehouseStorageTask::class)->create([
    //         'user_id' => $this->user->id,
    //         'status' => WarehouseStorageTask::STATUS_PICKING,
    //         'commodity_id' => $commodity->id,
    //     ]);

    //     $resposne = $this->adminSignIn()->post(route('admin.commodities-merge-preprocess.commodity-plans.store', [
    //         'fromCommodityIds' => [
    //             $commodity->id
    //         ],
    //         'userId' => $this->user->id,
    //         'planType' => CommodityPlan::PLAN_TYPE_DELETE,
    //     ]));

    //     $resposne->assertExactJson([
    //         'message' => '来源产品 - ' . $commodity->SKU . ' - 存在未完成的业务 - 不支持删除',
    //         'code' => 400,
    //     ]);

    //     // 产品不存在
    //     $resposne = $this->adminSignIn()->post(route('admin.commodities-merge-preprocess.commodity-plans.store', [
    //         'fromCommodityIds' => [
    //             '23432432532423'
    //         ],
    //         'userId' => $this->user->id,
    //         'planType' => CommodityPlan::PLAN_TYPE_DELETE,
    //     ]));
    //     $resposne->assertExactJson([
    //         'message' => '来源产品不存在',
    //         'code' => 400,
    //     ]);

    //     // 创建 SKU 重复产品
    //     $sku2 = 'SKU' . $this->user->id . '02';
    //     $commodity2 = factory(Commodity::class)->create([
    //         'user_id' => $this->user->id,
    //         'SKU' => $sku2,
    //         'barCode' => $this->user->id . '02',
    //     ]);
    //     $commodity2->addWarehouseMountedCount(10, $this->user->default_warehouse);

    //     // 产品有库存不支持删除
    //     $resposne = $this->adminSignIn()->post(route('admin.commodities-merge-preprocess.commodity-plans.store', [
    //         'fromCommodityIds' => [
    //             $commodity2->id
    //         ],
    //         'userId' => $this->user->id,
    //         'planType' => CommodityPlan::PLAN_TYPE_DELETE,
    //     ]));
    //     $resposne->assertExactJson([
    //         'message' => '来源产品 - ' . $commodity2->SKU . ' - 仓库 IL1 - 库存数为：10 - 不支持删除',
    //         'code' => 400,
    //     ]);

    //     // SKU 重复
    //     $resposne = $this->adminSignIn()->post(route('admin.commodities-merge-preprocess.commodity-plans.store', [
    //         'fromCommodityIds' => [
    //             $commodity->id
    //         ],
    //         'userId' => $this->user->id,
    //         'planType' => CommodityPlan::PLAN_TYPE_MODIFY,
    //         'toCommodity' => $commodity2->toArray()
    //     ]));
    //     $resposne->assertExactJson([
    //         'message' => 'SKU 已存在',
    //         'code' => 400,
    //     ]);

    //     // barCode 重复
    //     $commodity2->SKU =  $this->faker->regexify('/^\w{5}\d{2}(\_-){2}$/');
    //     $resposne = $this->adminSignIn()->post(route('admin.commodities-merge-preprocess.commodity-plans.store', [
    //         'fromCommodityIds' => [
    //             $commodity->id
    //         ],
    //         'userId' => $this->user->id,
    //         'planType' => CommodityPlan::PLAN_TYPE_MODIFY,
    //         'toCommodity' => $commodity2->toArray()
    //     ]));
    //     $resposne->assertExactJson([
    //         'message' => '条码 已存在',
    //         'code' => 400,
    //     ]);

    //     $uniqueCommodity = factory(UniqueCommodity::class)->create([
    //         'user_id' => $this->user->id,
    //     ]);

    //     // SKU 在产品唯一表重复
    //     $resposne = $this->adminSignIn()->post(route('admin.commodities-merge-preprocess.commodity-plans.store', [
    //         'fromCommodityIds' => [
    //             $commodity->id
    //         ],
    //         'userId' => $this->user->id,
    //         'planType' => CommodityPlan::PLAN_TYPE_MODIFY,
    //         'toCommodity' => $uniqueCommodity->toArray()
    //     ]));
    //     $resposne->assertExactJson([
    //         'message' => 'SKU 已存在',
    //         'code' => 400,
    //     ]);

    //     // barCode 在产品唯一表重复
    //     $uniqueCommodity->SKU =  $this->faker->regexify('/^\w{5}\d{2}(\_-){2}$/');
    //     $resposne = $this->adminSignIn()->post(route('admin.commodities-merge-preprocess.commodity-plans.store', [
    //         'fromCommodityIds' => [
    //             $commodity->id
    //         ],
    //         'userId' => $this->user->id,
    //         'planType' => CommodityPlan::PLAN_TYPE_MODIFY,
    //         'toCommodity' => $uniqueCommodity->toArray()
    //     ]));
    //     $resposne->assertExactJson([
    //         'message' => '条码 已存在',
    //         'code' => 400,
    //     ]);

    //     // 来源商品已创建过处理计划
    //     factory(CommodityPlan::class)->create([
    //         'from_commodity_id' => $commodity->id,
    //         'to_commodity_id' => $uniqueCommodity->id,
    //     ]);
    //     $resposne = $this->adminSignIn()->post(route('admin.commodities-merge-preprocess.commodity-plans.store', [
    //         'fromCommodityIds' => [
    //             $commodity->id
    //         ],
    //         'userId' => $this->user->id,
    //         'planType' => CommodityPlan::PLAN_TYPE_DELETE,
    //     ]));
    //     $resposne->assertExactJson([
    //         'message' => '来源产品 - ' . $commodity->SKU . ' 已创建过处理计划，请勿重复提交。 ',
    //         'code' => 400,
    //     ]);

    //     // 必须提交该用户该 SKU 的所有未处理产品
    //     $sku3 = 'SKU' . $this->user->id . '03';
    //     $commodity3 = factory(Commodity::class)->create([
    //         'user_id' => $this->user->id,
    //         'SKU' => $sku3,
    //     ]);
    //     $bulkCommodity3 = factory(BulkCommodity::class)->create([
    //         'user_id' => $this->user->id,
    //         'SKU' => $sku3,
    //     ]);
    //     factory(BulkCommodity::class)->create([
    //         'user_id' => $this->user->id,
    //         'SKU' => $sku3,
    //     ]);

    //     $resposne = $this->adminSignIn()->post(route('admin.commodities-merge-preprocess.commodity-plans.store', [
    //         'fromCommodityIds' => [
    //             $commodity3->id,
    //             $bulkCommodity3->id,
    //         ],
    //         'userId' => $this->user->id,
    //         'planType' => CommodityPlan::PLAN_TYPE_MERGE,
    //     ]));
    //     $resposne->assertExactJson([
    //         'message' => '来源产品 - 必须包含 ' . $this->user->id . ' SKU 为 ' . $commodity3->SKU . ' 的所有待处理产品',
    //         'code' => 400,
    //     ]);
    // }

    // /**
    //  * storeCommodityPlanMergeType - 创建「合并」类型产品处理计划 - 尺寸重量没变化 - 成功
    //  * @test
    //  * @group Unit/Controllers
    //  */
    // public function testStoreCommodityPlanMergeTypeDimensionNotChangeSuccess()
    // {
    //     // 创建 SKU 重复产品
    //     $sku1 = 'SKU' . $this->user->id . '01';
    //     $commodity = factory(Commodity::class)->create([
    //         'user_id' => $this->user->id,
    //         'SKU' => $sku1,
    //         'barCode' => $this->user->id . '01',
    //     ]);

    //     $bulkCommodity = factory(BulkCommodity::class)->create([
    //         'user_id'   => $this->user->id,
    //         'SKU'       => $sku1,
    //         'weight'    => $commodity->weight,
    //         'length'    => $commodity->length,
    //         'width'     => $commodity->width,
    //         'height'    => $commodity->height,
    //     ]);

    //     // 创建一个 SKU1 的已删除的唯一产品，不会提示 SKU、barCode 重复
    //     factory(UniqueCommodity::class)->create([
    //         'SKU' => $sku1,
    //         'barCode' => $commodity->barCode,
    //         'deleted_at' => now(),
    //     ]);

    //     $resposne = $this->adminSignIn()->post(route('admin.commodities-merge-preprocess.commodity-plans.store', [
    //         'fromCommodityIds' => [
    //             $commodity->id,
    //             $bulkCommodity->id,
    //         ],
    //         'userId' => $this->user->id,
    //         'planType' => CommodityPlan::PLAN_TYPE_MERGE,
    //         'toCommodity' => [
    //             "SKU" => $sku1,
    //             "barCode" => $commodity->barCode,
    //             'declareEnglishName' => $this->faker->realText(20),
    //             'declareChineseName' => $this->faker->realText(20),
    //             'description' => $this->faker->realText(20),
    //             'declareValue' => $this->faker->numerify('##'),
    //             'weight' => $commodity->weight,
    //             'length' => $commodity->length,
    //             'width' => $commodity->width,
    //             'height' => $commodity->height,
    //             'platformSKU' => $this->faker->numberBetween(1, 1000),
    //             'hsCode' => $this->faker->numberBetween(1, 1000),
    //             'provenance' => $this->faker->numberBetween(1, 1000),
    //             'hasBattery' => $this->faker->boolean(),
    //             'state' => 'enabled',
    //             'image' => 'image',
    //             'url' => 'url',
    //             'category_id' => $this->faker->numberBetween(1, 100),
    //             'sorting_count' => $this->faker->numberBetween(1, 100),
    //             'deprecated_storage_count' => $this->faker->numberBetween(1, 100),
    //             'lower_than' => $this->faker->numberBetween(1, 100),
    //             'return_scan' => $this->faker->numberBetween(1, 100),
    //             'shopify_id' => $this->faker->numberBetween(1, 100),
    //             'merged_at' => now(),
    //             'merged_commodity_id' => $this->faker->numberBetween(1, 100),
    //         ],
    //     ]));
    //     $resposne->assertOk();

    //     // 断言是否生成「产品处理计划」
    //     $this->assertEquals(2, CommodityPlan::query()->where([
    //         'user_id' => $this->user->id,
    //         'plan_type' => CommodityPlan::PLAN_TYPE_MERGE,
    //         'state' => CommodityPlan::STATE_DRAFT,
    //     ])->count());

    //     // 断言是否生成「唯一产品」
    //     $this->assertEquals(1, UniqueCommodity::query()->where([
    //         'user_id' => $this->user->id,
    //         'platformSKUs' => $commodity->SKU . ',' . $bulkCommodity->SKU,
    //         'need_measure' => false,
    //     ])->count());
    // }
}
