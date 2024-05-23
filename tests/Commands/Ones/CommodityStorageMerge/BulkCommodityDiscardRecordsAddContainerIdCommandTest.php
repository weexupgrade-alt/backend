<?php

namespace Tests\Commands\Ones\CommodityStorageMerge;

use App\BulkCommodityDiscardRecord;
use App\BulkWarehouseStorage;
use Database\Seeders\TestingSeeder;
use Tests\FeatureTestCase;

class BulkCommodityDiscardRecordsAddContainerIdCommandTest extends FeatureTestCase
{
    public function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate');
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
    }

    /**
     * 给管理员添加权限 - 成功
     * @test
     * @group feature/commands
     */
    public function testAddLetterContainerIdSuccess()
    {
        // 创建大宗储位
        $bulkWarehouseStorage = factory(BulkWarehouseStorage::class)->create();

        // 创建大宗商品弃置记录
        $bulkCommodityDiscardRecord = factory(BulkCommodityDiscardRecord::class)->create([
            'container' => $bulkWarehouseStorage->container_id
        ]);

        // 断言 container_id 是否为 null
        $this->assertNull($bulkCommodityDiscardRecord->container_id);


        // 添加储位 id
        $this->artisan('ones:bulk-commodity-discard-records-add-containerId')->assertSuccessful();
        $this->assertEquals(0, BulkCommodityDiscardRecord::query()->whereNull('container_id')->count());

        // 断言是否添加成功
        $bulkCommodityDiscardRecord->refresh();
        $this->assertEquals($bulkWarehouseStorage->id, $bulkCommodityDiscardRecord->container_id);
    }
}
