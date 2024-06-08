<?php

namespace Tests\Unit\Services\Inventory\StorageManager;

use App\AdminUser;
use App\BulkCommodity;
use App\BulkWarehouseEntry;
use App\BulkWarehouseStorage;
use App\Commodity;
use App\Services\Inventory\StorageManager\ShelvesManager;
use App\WarehouseEntry;
use App\WarehousesStorage;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\FeatureTestCase;

class ShelvesManagerTest extends FeatureTestCase
{
    use WithFaker;
    use DatabaseTransactions;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
        $this->admin = AdminUser::first();
    }

    /**
     * 验证DataTypeSwitchModelTrait类的modelCommodityQuery是否根据data_type返回对应的产品模型类
     * @group services-Inventory-StorageManager-ShelvesManagerTest
     * @return void
     * @throws \App\Exceptions\LogicException
     */
    public function testModelCommodityQuery()
    {
        auth('admin')->login($this->admin);
        $warehouseId = 1;
        $count = 2;
        $sourceType = ShelvesManager::SOURCE_TYPE_WAREHOUSE_ENTRIES;
        $sourceId = '123123';
        $commodity = factory(BulkCommodity::class)->create();
        $manager = new ShelvesManager('bulk_commodity', $commodity->id, $warehouseId, $count, $sourceType, $sourceId);
        $model = $manager->modelCommodityQuery();
        $count = $model->where("id", $commodity->id)->count();
        $this->assertEquals($count, 1);

        $commodity = factory(Commodity::class)->create();
        $manager = new ShelvesManager('commodity', $commodity->id, $warehouseId, $count, $sourceType, $sourceId);
        $model = $manager->modelCommodityQuery();
        $count = $model->where("id", $commodity->id)->count();
        $this->assertEquals($count, 1);
    }

    /**
     * 验证DataTypeSwitchModelTrait类的modelWarehousesStorageQuery是否根据data_type返回对应的储位模型类
     * @group services-Inventory-StorageManager-ShelvesManagerTest
     * @return void
     * @throws \App\Exceptions\LogicException
     */
    public function testmodelWarehousesStorageQuery()
    {
        auth('admin')->login($this->admin);
        $warehouseId = 1;
        $count = 2;
        $sourceType = ShelvesManager::SOURCE_TYPE_WAREHOUSE_ENTRIES;
        $sourceId = '123123';
        $commodity = factory(BulkCommodity::class)->create();
        $storage = factory(BulkWarehouseStorage::class)->create();
        $manager = new ShelvesManager('bulk_commodity', $commodity->id, $warehouseId, $count, $sourceType, $sourceId);
        $model = $manager->modelWarehousesStorageQuery();
        $count = $model->where("id", $storage->id)->count();
        $this->assertEquals($count, 1);

        $commodity = factory(Commodity::class)->create();
        $storage = factory(WarehousesStorage::class)->create();
        $manager = new ShelvesManager('commodity', $commodity->id, $warehouseId, $count, $sourceType, $sourceId);
        $model = $manager->modelWarehousesStorageQuery();
        $count = $model->where("id", $storage->id)->count();
        $this->assertEquals($count, 1);
    }

    /**
     * 验证DataTypeSwitchModelTrait类的modelEntryQuery是否根据data_type返回对应的储位模型类
     * @group services-Inventory-StorageManager-ShelvesManagerTest
     * @return void
     * @throws \App\Exceptions\LogicException
     */
    public function testmodelEntryQuery()
    {
        auth('admin')->login($this->admin);
        $warehouseId = 1;
        $count = 2;
        $sourceType = ShelvesManager::SOURCE_TYPE_WAREHOUSE_ENTRIES;
        $sourceId = '123123';
        $commodity = factory(BulkCommodity::class)->create();
        $entry = factory(BulkWarehouseEntry::class)->create();
        $manager = new ShelvesManager('bulk_commodity', $commodity->id, $warehouseId, $count, $sourceType, $sourceId);
        $model = $manager->modelEntryQuery();
        $count = $model->where("id", $entry->id)->count();
        $this->assertEquals($count, 1);

        $commodity = factory(Commodity::class)->create();
        $entry = factory(WarehouseEntry::class)->create();
        $manager = new ShelvesManager('commodity', $commodity->id, $warehouseId, $count, $sourceType, $sourceId);
        $model = $manager->modelEntryQuery();
        $count = $model->where("id", $entry->id)->count();
        $this->assertEquals($count, 1);
    }

    /**
     * 异常测试
     * @group services-Inventory-StorageManager-ShelvesManagerTest
     * @return void
     */
    public function testException()
    {
        auth('admin')->login($this->admin);
        $warehouseId = 1;
        $count = 2;
        $sourceType = ShelvesManager::SOURCE_TYPE_WAREHOUSE_ENTRIES;
        $sourceId = '123123';
        $commodity = factory(BulkCommodity::class)->create();
        $this->expectExceptionMessage('setDataType 只能为commodity 或 bulk_commodity');
        new ShelvesManager('bulk_commoditys', $commodity->id, $warehouseId, $count, $sourceType, $sourceId);
    }

    /**
     * 异常测试
     * @group services-Inventory-StorageManager-ShelvesManagerTest
     * @return void
     */
    public function testExceptionCommodityQuery()
    {
        auth('admin')->login($this->admin);
        $warehouseId = 1;
        $count = 2;
        $sourceType = ShelvesManager::SOURCE_TYPE_WAREHOUSE_ENTRIES;
        $sourceId = '123123';
        $commodity = factory(BulkCommodity::class)->create();
        $this->expectExceptionMessage('dataType 只能为commodity 或 bulk_commodity');
        $manager = new ShelvesManager('bulk_commodity', $commodity->id, $warehouseId, $count, $sourceType, $sourceId);
        $manager->modelCommodityQuery('bulk_commoditys');
    }

    /**
     * 异常测试
     * @group services-Inventory-StorageManager-ShelvesManagerTest
     * @return void
     */
    public function testExceptionWarehousesStorageQuery()
    {
        auth('admin')->login($this->admin);
        $warehouseId = 1;
        $count = 2;
        $sourceType = ShelvesManager::SOURCE_TYPE_WAREHOUSE_ENTRIES;
        $sourceId = '123123';
        $commodity = factory(BulkCommodity::class)->create();
        $this->expectExceptionMessage('dataType 只能为commodity 或 bulk_commodity');
        $manager = new ShelvesManager('bulk_commodity', $commodity->id, $warehouseId, $count, $sourceType, $sourceId);
        $manager->modelWarehousesStorageQuery('bulk_commoditys');
    }

    /**
     * 异常测试
     * @group services-Inventory-StorageManager-ShelvesManagerTest
     * @return void
     */
    public function testExceptionEntryQuery()
    {
        auth('admin')->login($this->admin);
        $warehouseId = 1;
        $count = 2;
        $sourceType = ShelvesManager::SOURCE_TYPE_WAREHOUSE_ENTRIES;
        $sourceId = '123123';
        $commodity = factory(BulkCommodity::class)->create();
        $this->expectExceptionMessage('dataType 只能为commodity 或 bulk_commodity');
        $manager = new ShelvesManager('bulk_commodity', $commodity->id, $warehouseId, $count, $sourceType, $sourceId);
        $manager->modelEntryQuery('bulk_commoditys');
    }
}
