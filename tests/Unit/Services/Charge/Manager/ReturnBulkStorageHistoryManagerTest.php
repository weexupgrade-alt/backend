<?php

namespace Tests\Unit\Services\Charge\Manager;

use App\BulkCommodity;
use App\BulkStorageBox;
use App\BulkStorageBoxItem;
use App\BulkStorageHistory;
use App\BulkWarehousesPutCommodityBatch;
use App\BulkWarehousesPutStorageBatch;
use App\BulkWarehouseStorage;
use App\Services\Charge\Manager\ReturnBulkStorageHistoryManager;
use App\Services\Charge\Schedule\ScheduleReturnBulkStorageHistory;
use App\User;
use Carbon\Carbon;
use Database\Seeders\TestingSeeder;
use Mockery;
use Tests\FeatureTestCase;

class ReturnBulkStorageHistoryManagerTest extends FeatureTestCase
{
    public function setUp(): void
    {
        parent::setUp();
        $this->mockUserPanel([]);
        $this->seed(TestingSeeder::class);
        $this->user = User::find(80000);
    }
    /**
     * @group Unit/Services/Charge/Manager
     * 测试周期扣费调用的费用
     */
//    public function testChargeItemsPeriodically()
//    {
//        $methods = [
//            'getStorageCharge',
//        ];
//        $mock = $this->getMockBuilder(ReturnBulkStorageHistoryManager::class)->disableOriginalConstructor()->setMethods($methods)->getMock();
//        foreach ($methods as $methodName) {
//            $mock->expects($this->once())->method($methodName);
//        }
//        $mock->chargeItemsPeriodically();
//    }
    /**
     * @group Unit/Services/Charge/Manager
     * 测试获取仓储费
     */
    public function testGetStorageCharge()
    {
        $commodity = factory(BulkCommodity::class)->create([
            'user_id' => $this->user->id,
            'width' => 150,
            'height' => 150,
            'weight' => 150,
            'length' => 150,
        ]);
        $bulkWarehouseStorage = factory(BulkWarehouseStorage::class)->create([
            'warehouse_id' => 1,
            'type' => BulkWarehouseStorage::TYPE_BOX,
            'user_id' => $commodity->user_id,
            'is_transport' => false,
        ]);
        $bulkStorageBox = factory(BulkStorageBox::class)->create([
            'container_id' => $bulkWarehouseStorage->id,
        ]);
        // 创建大宗批次
        $bulkPutBatch = factory(BulkWarehousesPutStorageBatch::class)->create([
            'source' => BulkWarehouseStorage::SOURCE_RETURN_PLAN_ENTRY,
        ]);
        $bulkPutCommodityBatch = factory(BulkWarehousesPutCommodityBatch::class)->create([
           'parent_batch_id' => $bulkPutBatch->id,
           'commodity_id' => $commodity->id,
        ]);

        $bulkStorageBoxItem = factory(BulkStorageBoxItem::class)->create([
            'commodity_id' => $commodity->id,
            'box_id' => $bulkStorageBox->id,
            'mounted_count' => 1,
            'next_paid_at' => Carbon::now()->subDays(90),
            'storage_batch_id' => $bulkPutBatch->id,
            'container_id' => $bulkWarehouseStorage->container_id,
            'warehouse_id' => $bulkWarehouseStorage->warehouse_id,
            'storage_area' => $bulkWarehouseStorage->storage_area,
            'put_on_at' => Carbon::now()->subDays(90),
        ]);
        $bulkStorageHistory = factory(BulkStorageHistory::class)->create([
            'container_id' => $bulkWarehouseStorage->id,
            'user_id' => $commodity->user_id,
            'released_at' => null,
            'last_executed_at' => null,
            'type' => 'box',
        ]);
        $schedule = Mockery::mock(ScheduleReturnBulkStorageHistory::class)->makePartial();
        $schedule->shouldReceive('getScheduleDate')->andReturn(Carbon::now()->format('Y-m-d'));

        $manager = new ReturnBulkStorageHistoryManager($bulkPutCommodityBatch);
        $this->setPrivateValue($manager, 'scheduleService', $schedule);
        $manager->setMeta(['warehouse_id' => 1]);
        $charge = $manager->getStorageCharge();
        $this->assertEquals(2.03, $charge->price());
    }
    /**
     * @group Unit/Services/Charge/Manager
     * 测试获取仓储费异常
     */
//    public function testGetStorageChargeExceptionInTwelveHours()
//    {
//        $bulkWarehouseStorage = factory(BulkWarehouseStorage::class)->create([
//            'warehouse_id' => 1,
//            'type' => BulkWarehouseStorage::TYPE_BOX,
//            'user_id' => $this->user->id,
//        ]);
//        $bulkStorageHistory = factory(BulkStorageHistory::class)->create([
//            'type' => BulkWarehouseStorage::TYPE_BOX,
//            'container_id' => $bulkWarehouseStorage->id,
//            'user_id' => $this->user->id,
//            'released_at' => null,
//            'last_executed_at' => Carbon::now(),
//            'held_at' => Carbon::now()->subDays(400),
//        ]);
//        $manager = new ReturnBulkStorageHistoryManager($bulkStorageHistory);
//        $this->expectExceptionMessage('last_paid_at was executed in 12 hours.');
//        $manager->getStorageCharge();
//    }
//    /**
//     * @group Unit/Services/Charge/Manager
//     * 测试获取仓储费 - 上架数量为0
//     */
//    public function testGetStorageChargeNull()
//    {
//        $commodity = factory(BulkCommodity::class)->create([
//            'user_id' => $this->user->id
//        ]);
//        $bulkWarehouseStorage = factory(BulkWarehouseStorage::class)->create([
//            'warehouse_id' => 1,
//            'type' => BulkWarehouseStorage::TYPE_BOX,
//            'user_id' => $commodity->user_id,
//        ]);
//        $bulkStorageBox = factory(BulkStorageBox::class)->create([
//            'container_id' => $bulkWarehouseStorage->id,
//        ]);
//        $bulkStorageBoxItem = factory(BulkStorageBoxItem::class)->create([
//            'commodity_id' => $commodity->id,
//            'box_id' => $bulkStorageBox->id,
//            'mounted_count' => 0,
//        ]);
//        $bulkStorageHistory = factory(BulkStorageHistory::class)->create([
//            'container_id' => $bulkWarehouseStorage->id,
//            'user_id' => $commodity->user_id,
//            'released_at' => null,
//            'last_executed_at' => null
//        ]);
//        $schedule = Mockery::mock(ScheduleReturnBulkStorageHistory::class)->makePartial();
//        $manager = new ReturnBulkStorageHistoryManager($bulkStorageHistory);
//        $this->setPrivateValue($manager, 'scheduleService', $schedule);
//        $manager->setMeta(['warehouse_id' => 1]);
//        $this->assertNull($manager->getStorageCharge());
//    }
}
