<?php

namespace Feature\Http\Controllers\Home;

use App\BulkCommodity;
use App\Commodity;
use App\Models\WarehouseStorageTask;
use App\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\FeatureTestCase;

class WarehouseStorageTaskControllerTest extends FeatureTestCase
{
    use DatabaseTransactions;
    use WithFaker;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);

        $user = User::query()->first();
        $this->user = $user;
        $this->mockMessageServer();
    }


    public function testIndexFilterSkuAndBarcode()
    {
        $bulkCommodity = factory(BulkCommodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
            'SKU' => $bulkCommodity->SKU,
        ]);
        // 测试大转小任务
        $taskBulkToCommodity = factory(WarehouseStorageTask::class)->create([
            'source_type' => $this->faker->randomElement([
                WarehouseStorageTask::SOURCE_BULK_COMMODITY_CHANGE_TYPE,
                WarehouseStorageTask::SOURCE_RETURN_PLAN_COMMODITY_CHANGE_TYPE,
            ]),
            'user_id' => $this->user->id,
            'commodity_id' => $bulkCommodity->id,
            'warehouse_id' => 1,
        ]);
        // 大转小任务，按照 大宗 小包商品的 sku / barcode 搜索，应当都能搜索出这个商品
        $this->getListByBarcodeAndAssertSeeTask($commodity->barCode, $taskBulkToCommodity, WarehouseStorageTask::SOURCE_BULK_COMMODITY_CHANGE_TYPE);
        $this->getListByBarcodeAndAssertSeeTask($commodity->SKU, $taskBulkToCommodity, WarehouseStorageTask::SOURCE_BULK_COMMODITY_CHANGE_TYPE);
        $this->getListByBarcodeAndAssertSeeTask($bulkCommodity->barCode, $taskBulkToCommodity, WarehouseStorageTask::SOURCE_BULK_COMMODITY_CHANGE_TYPE);
        $this->getListByBarcodeAndAssertSeeTask($bulkCommodity->SKU, $taskBulkToCommodity, WarehouseStorageTask::SOURCE_BULK_COMMODITY_CHANGE_TYPE);

        // 测试小转大任务
        $taskCommodityToBulk = factory(WarehouseStorageTask::class)->create([
            'source_type' => WarehouseStorageTask::SOURCE_COMMODITIES_CHANGE_TYPE,
            'user_id' => $this->user->id,
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
        ]);
        $taskCommodityToBulk->log()->create([
            'meta' => [
                'new_barCode' => $bulkCommodity->barCode,
            ],
        ]);
        $this->getListByBarcodeAndAssertSeeTask($commodity->barCode, $taskCommodityToBulk, WarehouseStorageTask::SOURCE_COMMODITIES_CHANGE_TYPE);
        $this->getListByBarcodeAndAssertSeeTask($commodity->SKU, $taskCommodityToBulk, WarehouseStorageTask::SOURCE_COMMODITIES_CHANGE_TYPE);
        $this->getListByBarcodeAndAssertSeeTask($bulkCommodity->barCode, $taskCommodityToBulk, WarehouseStorageTask::SOURCE_COMMODITIES_CHANGE_TYPE);
        $this->getListByBarcodeAndAssertSeeTask($bulkCommodity->SKU, $taskCommodityToBulk, WarehouseStorageTask::SOURCE_COMMODITIES_CHANGE_TYPE);
    }

    /**
     * @param mixed $commodity
     * @param mixed $taskBulkToCommodity
     * @return \Illuminate\Testing\TestResponse
     */
    public function getListByBarcodeAndAssertSeeTask($barcode, $task, $sourceType): \Illuminate\Testing\TestResponse
    {
        $response = $this->adminSignIn()->get(route('admin.storage-task.list') . '?' . http_build_query([
                'barCode' => $barcode,
                'source_type' => $sourceType,
            ]));
        $response->assertOk()->assertSee($task->id);
        return $response;
    }
}
