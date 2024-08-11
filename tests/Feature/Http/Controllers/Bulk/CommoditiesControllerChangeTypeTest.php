<?php

namespace Tests\Feature\Http\Controllers\Bulk;

use App\BulkCommodity;
use App\BulkStorageBox;
use App\BulkStorageBoxItem;
use App\BulkStorageHistory;
use App\BulkWarehouseStorage;
use App\Commodity;
use App\CommodityPlan;
use App\Models\WarehouseStorageTask;
use App\UniqueCommodity;
use App\User;
use App\WarehouseInventoryLog;
use App\WarehousesStorage;
use App\WarehousesStorageCommodity;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Testing\Assert;
use Tests\FeatureTestCase;

/**
 * original_file = /www/zipto/app/Http/Controllers/Bulk/CommoditiesController.php
 */
class CommoditiesControllerChangeTypeTest extends FeatureTestCase
{
    use DatabaseTransactions;

    private int $userId = 80000;
    private int $warehouseId = 1;

    private string $uri = 'bulk-service/commodities/%s/change-type';


    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
        $userInfo = User::where(['id' => 80000])->first();
        $this->signIn($userInfo);
        $this->mockMessageServer();
        $this->user = User::where(['id' => $this->userId])->first();
    }

    /**
     * ChangeType 提交的JSON格式
     * @param int $mountedCount
     * @return array
     */
    private function formatGetChangeTypeBody(int $count)
    {
        return [
            'count' => $count,
            'type' => WarehouseStorageTask::SOURCE_BULK_COMMODITY_CHANGE_TYPE,
        ];
    }

    /**
     * @param array $chargeDetails
     * @param string $chargeName
     * @return bool
     */
    private function checkChargeExist(array $chargeDetails, string $chargeName)
    {
        foreach ($chargeDetails as $chargeVal) {
            if (isset($chargeVal['name']) && $chargeVal['name'] == $chargeName) {
                return true;
            }
        }
        return false;
    }

    /**
     * 构造数据
     * @return void
     */
    private function factoryChangeType(int $mountedCount = 1)
    {
        $userId = $this->userId;
        $warehouseId = $this->warehouseId;
        $bulkCommodity = factory(BulkCommodity::class)->create([
            'user_id' => $userId,
        ]);
        $bulkWarehouseStorage = factory(BulkWarehouseStorage::class)->create([
            'warehouse_id' => $warehouseId,
            'type' => BulkWarehouseStorage::TYPE_BOX,
            'user_id' => $userId,
            'is_transport' => false,
        ]);
        $bulkStorageBox = factory(BulkStorageBox::class)->create([
            'container_id' => $bulkWarehouseStorage->id,
        ]);
        $bulkStorageBoxItem = factory(BulkStorageBoxItem::class)->create([
            'box_id' => $bulkStorageBox->id,
            'commodity_id' => $bulkCommodity->id,
            'mounted_count' => $mountedCount,
        ]);
        factory(BulkStorageHistory::class)->create([
            'container_id' => $bulkWarehouseStorage->id,
            'released_at' => null,
            'user_id' => $userId
        ]);
        return [$bulkCommodity, $bulkStorageBoxItem];
    }

    /**
     * @group warehouses_storage_3.0
     * @return void
     */
    public function testBulkCommodityChangeToCommodityUniqueCommodityIdNull()
    {
        $this->withExceptionHandling();
        [$bulkCommodity, $batch] = $this->factoryChangeType(10);

        $newBarcode = $this->faker->numerify('#####');
        $body = $this->formatGetChangeTypeBody(1, $newBarcode);
        $response = $this->signIn($this->user)->json('PATCH', sprintf($this->uri, $bulkCommodity->id), $body);
        $response->assertStatus(200);

        // 断言对应的小包商品 unique_commodity_id 是否符合预期
        $commodity = Commodity::query()->where('SKU', $bulkCommodity->SKU)->first();
        $this->assertNotNull($commodity);
        $this->assertNull($commodity->unique_commodity_id);
    }

    /**
     * @group warehouses_storage_3.0
     * @return void
     */
    public function testBulkCommodityChangeToCommodityHasUniqueCommodityId()
    {
        $this->withExceptionHandling();
        [$bulkCommodity, $batch] = $this->factoryChangeType(10);
        $uniqueCommodity = factory(UniqueCommodity::class)->create();
        $bulkCommodity->unique_commodity_id = $uniqueCommodity->id;
        $bulkCommodity->save();

        $newBarcode = $this->faker->numerify('#####');
        $body = $this->formatGetChangeTypeBody(1, $newBarcode);
        $response = $this->signIn($this->user)->json('PATCH', sprintf($this->uri, $bulkCommodity->id), $body);
        $response->assertStatus(200);

        // 断言对应的小包商品 unique_commodity_id 是否符合预期
        $commodity = Commodity::query()->where('SKU', $bulkCommodity->SKU)->first();
        $this->assertNotNull($commodity);
        $this->assertEquals($uniqueCommodity->id, $commodity->unique_commodity_id);
    }

    /**
     * @group warehouses_storage_3.0
     * @return void
     */
    public function testBulkCommodityChangeToCommodityHasProcessingPlan()
    {
        $this->withExceptionHandling();
        [$bulkCommodity, $batch] = $this->factoryChangeType(10);
        $uniqueCommodity = factory(UniqueCommodity::class)->create();
        $bulkCommodity->unique_commodity_id = $uniqueCommodity->id;
        $bulkCommodity->save();

        factory(CommodityPlan::class)->create([
            'plan_type'         => CommodityPlan::PLAN_TYPE_PRESERVE,
            'state'             => CommodityPlan::STATE_PROCESSING,
            'user_id'           => $bulkCommodity->user_id,
            'from_commodity_id' => $bulkCommodity->id,
            'to_commodity_id'   => $uniqueCommodity->id,
            'from_SKU'          => $bulkCommodity->SKU,
            'from_barCode'      => $bulkCommodity->barCode,
        ]);

        $newBarcode = $this->faker->numerify('#####');
        $body = $this->formatGetChangeTypeBody(1, $newBarcode);
        $response = $this->signIn($this->user)->json('PATCH', sprintf($this->uri, $bulkCommodity->id), $body);
        $response->assertStatus(422);
        $response->assertExactJson([
            'message' => '不能进行转换，大宗商品有进行中的产品处理计划',
            'code' => 422,
        ]);
    }
}
