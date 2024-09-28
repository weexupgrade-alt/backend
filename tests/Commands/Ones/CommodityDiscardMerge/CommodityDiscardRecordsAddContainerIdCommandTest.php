<?php

namespace Tests\Commands\Ones\CommodityDiscardMerge;

use App\CommodityDiscardRecord;
use App\WarehousesStorage;
use Database\Seeders\TestingSeeder;
use Tests\FeatureTestCase;

class CommodityDiscardRecordsAddContainerIdCommandTest extends FeatureTestCase
{
    public function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate');
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
    }

    /**
     * 给小包弃置就补充 container_id 字段 - 成功
     * @test
     * @group feature/commands
     */
    public function testAddContainerIdSuccess()
    {
        // 创建储位
        $warehouseStorage = factory(WarehousesStorage::class)->create();

        // 创建大宗商品弃置记录
        $commodityDiscardRecord = factory(CommodityDiscardRecord::class)->create([
            'container' => 'stack-' . $warehouseStorage->container_id . ';',
            'container_id' => null,
        ]);

        // 断言 container_id 是否为 null
        $this->assertNull($commodityDiscardRecord->container_id);


        // 添加储位 id
        $this->artisan('ones:commodity-discard-records-add-containerId')->assertSuccessful();
        $this->assertEquals(0, CommodityDiscardRecord::query()->whereNull('container_id')->count());

        // 断言是否添加成功
        $commodityDiscardRecord->refresh();
        $this->assertEquals($warehouseStorage->id, $commodityDiscardRecord->container_id);
    }
}
