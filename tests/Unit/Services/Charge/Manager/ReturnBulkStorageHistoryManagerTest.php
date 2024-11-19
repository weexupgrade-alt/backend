<?php

namespace Tests\Unit\Services\Charge\Manager;

use App\Commodity;
use App\BulkStorageBox;
use App\BulkStorageBoxItem;
use App\BulkStorageHistory;
use App\BulkWarehousesPutCommodityBatch;
use App\BulkWarehousesPutStorageBatch;
use App\BulkWarehouseStorage;
use App\Services\Charge\Manager\ReturnBulkStorageHistoryManager;
use App\Services\Charge\Schedule\ScheduleReturnBulkStorageHistory;
use App\WarehouseStorageBox;
use App\WarehouseStorageHistory;
use App\User;
use App\Warehouse;
use App\PutawayWarehouseCommodityBatch;
use App\PutawayWarehouseStorageBatch;
use App\WarehouseStorage;
use App\WarehouseStorageBoxCommodity;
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
    public function testChargeItemsPeriodically()
    {
        $methods = [
            'getStorageCharge',
            'extraCharge'
        ];
        $mock = $this->getMockBuilder(ReturnBulkStorageHistoryManager::class)->disableOriginalConstructor()->setMethods($methods)->getMock();
        foreach ($methods as $methodName) {
            $mock->expects($this->once())->method($methodName);
        }
        $mock->chargeItemsPeriodically();
    }

    /**
     * @group Unit/Services/Charge/Manager
     * 测试获取仓储费
     * 80000 用户独立设置
     */
    public function testGetStorageChargeSpecialUserSuccess()
    {
        // T_Oversize
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
            'width' => 150,
            'height' => 150,
            'weight' => 150,
            'length' => 150,
        ]);
        $bulkWarehouseStorage = factory(WarehouseStorage::class)->create([
            'warehouse_id' => 1,
            'type' => WarehouseStorage::TYPE_BOX,
            'user_id' => $commodity->user_id,
            'is_transport' => false,
        ]);
        $bulkStorageBox = factory(WarehouseStorageBox::class)->create([
            'container_id' => $bulkWarehouseStorage->id,
        ]);
        // 创建大宗批次
        $bulkPutBatch = factory(PutawayWarehouseStorageBatch::class)->create([
            'source' => WarehouseStorage::SOURCE_RETURN_PLAN_ENTRY,
        ]);
        $bulkPutCommodityBatch = factory(PutawayWarehouseCommodityBatch::class)->create([
            'parent_batch_id' => $bulkPutBatch->id,
            'commodity_id' => $commodity->id,
        ]);
        $bulkStorageBoxItem = factory(WarehouseStorageBoxCommodity::class)->create([
            'commodity_id' => $commodity->id,
            'box_id' => $bulkStorageBox->id,
            'mounted_count' => 1,
            'storage_batch_id' => $bulkPutBatch->id,
            'container_id' => $bulkWarehouseStorage->container_id,
            'warehouse_id' => $bulkWarehouseStorage->warehouse_id,
            'storage_area' => $bulkWarehouseStorage->storage_area,
            'put_on_at' => Carbon::now()->subDays(100),
            'last_executed_at' => Carbon::now()->subDays(100),
        ]);
        $bulkStorageHistory = factory(WarehouseStorageHistory::class)->create([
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
        $this->setPrivateValue($manager, 'today', Carbon::now());
        $manager->setMeta(['warehouse_id' => 1]);
        $charge = $manager->getStorageCharge();
        $this->assertEquals(3.04, $charge->price());
    }

    /**
     * @group Unit/Services/Charge/Manager
     * 测试获取仓储费
     * 80000 用户独立设置加元
     */
    public function testGetStorageChargeSpecialUserCadSuccess()
    {
        $warehouse = factory(Warehouse::class)->create([
            'currency' => 'CAD',
        ]);
        // T_LRG
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
            'width' => 50,
            'height' => 50,
            'weight' => 50,
            'length' => 50,
        ]);
        $bulkWarehouseStorage = factory(WarehouseStorage::class)->create([
            'warehouse_id' => $warehouse->id,
            'type' => WarehouseStorage::TYPE_BOX,
            'user_id' => $commodity->user_id,
            'is_transport' => false,
        ]);
        $bulkStorageBox = factory(WarehouseStorageBox::class)->create([
            'container_id' => $bulkWarehouseStorage->id,
        ]);
        // 创建大宗批次
        $bulkPutBatch = factory(PutawayWarehouseStorageBatch::class)->create([
            'source' => WarehouseStorage::SOURCE_RETURN_PLAN_ENTRY,
        ]);
        $bulkPutCommodityBatch = factory(PutawayWarehouseCommodityBatch::class)->create([
            'parent_batch_id' => $bulkPutBatch->id,
            'commodity_id' => $commodity->id,
        ]);

        $bulkStorageBoxItem = factory(WarehouseStorageBoxCommodity::class)->create([
            'commodity_id' => $commodity->id,
            'box_id' => $bulkStorageBox->id,
            'mounted_count' => 1,
            'storage_batch_id' => $bulkPutBatch->id,
            'container_id' => $bulkWarehouseStorage->container_id,
            'warehouse_id' => $bulkWarehouseStorage->warehouse_id,
            'storage_area' => $bulkWarehouseStorage->storage_area,
            'put_on_at' => Carbon::now()->subDays(100),
            'last_executed_at' => Carbon::now()->subDays(100),
        ]);
        $bulkStorageHistory = factory(WarehouseStorageHistory::class)->create([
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
        $this->setPrivateValue($manager, 'today', Carbon::now());
        $manager->setMeta(['warehouse_id' => $warehouse->id]);
        $charge = $manager->getStorageCharge();
        $this->assertEquals(0.14, $charge->price());
    }

    /**
     * @group Unit/Services/Charge/Manager
     * 测试获取仓储费 - 通用设置
     */
    public function testGetStorageChargeSuccess()
    {
        // T_Oversize
        $commodity = factory(Commodity::class)->create([
            'width' => 150,
            'height' => 150,
            'weight' => 150,
            'length' => 150,
        ]);
        $bulkWarehouseStorage = factory(WarehouseStorage::class)->create([
            'warehouse_id' => 1,
            'type' => WarehouseStorage::TYPE_BOX,
            'user_id' => $commodity->user_id,
            'is_transport' => false,
        ]);
        $bulkStorageBox = factory(WarehouseStorageBox::class)->create([
            'container_id' => $bulkWarehouseStorage->id,
        ]);
        // 创建大宗批次
        $bulkPutBatch = factory(PutawayWarehouseStorageBatch::class)->create([
            'source' => WarehouseStorage::SOURCE_RETURN_PLAN_ENTRY,
        ]);
        $bulkPutCommodityBatch = factory(PutawayWarehouseCommodityBatch::class)->create([
            'parent_batch_id' => $bulkPutBatch->id,
            'commodity_id' => $commodity->id,
        ]);

        $bulkStorageBoxItem = factory(WarehouseStorageBoxCommodity::class)->create([
            'commodity_id' => $commodity->id,
            'box_id' => $bulkStorageBox->id,
            'mounted_count' => 1,
            'storage_batch_id' => $bulkPutBatch->id,
            'container_id' => $bulkWarehouseStorage->container_id,
            'warehouse_id' => $bulkWarehouseStorage->warehouse_id,
            'storage_area' => $bulkWarehouseStorage->storage_area,
            'put_on_at' => Carbon::now()->subDays(400),
            'last_executed_at' => Carbon::now()->subDays(100),
        ]);
        $bulkStorageHistory = factory(WarehouseStorageHistory::class)->create([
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
        $this->setPrivateValue($manager, 'today', Carbon::now());
        $manager->setMeta(['warehouse_id' => 1]);
        $charge = $manager->getStorageCharge();
        $this->assertEquals(17.55, $charge->price());
    }

    /**
     * @group Unit/Services/Charge/Manager
     * 测试获取仓储费 - 通用加元设置
     */
    public function testGetStorageChargeCadSuccess()
    {
        $warehouse = factory(Warehouse::class)->create([
            'currency' => 'CAD',
        ]);
        // T_LRG
        $commodity = factory(Commodity::class)->create([
            'width' => 50,
            'height' => 50,
            'weight' => 50,
            'length' => 50,
        ]);
        $bulkWarehouseStorage = factory(WarehouseStorage::class)->create([
            'warehouse_id' => $warehouse->id,
            'type' => WarehouseStorage::TYPE_BOX,
            'user_id' => $commodity->user_id,
            'is_transport' => false,
        ]);
        $bulkStorageBox = factory(WarehouseStorageBox::class)->create([
            'container_id' => $bulkWarehouseStorage->id,
        ]);
        // 创建大宗批次
        $bulkPutBatch = factory(PutawayWarehouseStorageBatch::class)->create([
            'source' => BulkWarehouseStorage::SOURCE_RETURN_PLAN_ENTRY,
        ]);
        $bulkPutCommodityBatch = factory(PutawayWarehouseCommodityBatch::class)->create([
            'parent_batch_id' => $bulkPutBatch->id,
            'commodity_id' => $commodity->id,
        ]);

        $bulkStorageBoxItem = factory(WarehouseStorageBoxCommodity::class)->create([
            'commodity_id' => $commodity->id,
            'box_id' => $bulkStorageBox->id,
            'mounted_count' => 1,
            'storage_batch_id' => $bulkPutBatch->id,
            'container_id' => $bulkWarehouseStorage->container_id,
            'warehouse_id' => $bulkWarehouseStorage->warehouse_id,
            'storage_area' => $bulkWarehouseStorage->storage_area,
            'put_on_at' => Carbon::now()->subDays(400),
            'last_executed_at' => Carbon::now()->subDays(100),
        ]);
        $bulkStorageHistory = factory(WarehouseStorageHistory::class)->create([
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
        $this->setPrivateValue($manager, 'today', Carbon::now());
        $manager->setMeta(['warehouse_id' => $warehouse->id]);
        $charge = $manager->getStorageCharge();
        $this->assertEquals(0.63, $charge->price());
    }

    /**
     * @group Unit/Services/Charge/Manager
     * 测试获取仓储费异常
     */
    public function testGetStorageChargeExceptionInTwelveHoursSuccess()
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        $bulkWarehouseStorage = factory(WarehouseStorage::class)->create([
            'warehouse_id' => 1,
            'type' => WarehouseStorage::TYPE_BOX,
            'is_transport' => false,
            'user_id' => $this->user->id,
        ]);
        $bulkStorageBox = factory(WarehouseStorageBox::class)->create([
            'container_id' => $bulkWarehouseStorage->id,
        ]);
        // 创建大宗批次
        $bulkPutBatch = factory(PutawayWarehouseStorageBatch::class)->create([
            'source' => WarehouseStorage::SOURCE_RETURN_PLAN_ENTRY,
        ]);
        $bulkPutCommodityBatch = factory(PutawayWarehouseCommodityBatch::class)->create([
            'parent_batch_id' => $bulkPutBatch->id,
            'commodity_id' => $commodity->id,
        ]);
        $bulkStorageBoxItem = factory(WarehouseStorageBoxCommodity::class)->create([
            'commodity_id' => $commodity->id,
            'box_id' => $bulkStorageBox->id,
            'mounted_count' => 1,
            'last_executed_at' => Carbon::now(),
            'storage_batch_id' => $bulkPutBatch->id,
            'container_id' => $bulkWarehouseStorage->container_id,
            'warehouse_id' => $bulkWarehouseStorage->warehouse_id,
            'storage_area' => $bulkWarehouseStorage->storage_area,
            'put_on_at' => Carbon::now()->subDays(90),
        ]);
        $bulkStorageHistory = factory(WarehouseStorageHistory::class)->create([
            'container_id' => $bulkWarehouseStorage->id,
            'user_id' => $this->user->id,
            'released_at' => null,
            'last_executed_at' => null,
            'type' => 'box',
        ]);
        $manager = new ReturnBulkStorageHistoryManager($bulkPutCommodityBatch);
        $this->expectExceptionMessage('last_paid_at was executed in 12 hours.');
        $manager->getStorageCharge();
    }

    /**
     * @group Unit/Services/Charge/Manager
     * 测试获取仓储费 - 上架数量为0
     */
    public function testGetStorageChargeZeroSuccess()
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id
        ]);
        $bulkWarehouseStorage = factory(WarehouseStorage::class)->create([
            'warehouse_id' => 1,
            'is_transport' => false,
            'type' => WarehouseStorage::TYPE_BOX,
            'user_id' => $commodity->user_id,
        ]);
        $bulkStorageBox = factory(WarehouseStorageBox::class)->create([
            'container_id' => $bulkWarehouseStorage->id,
        ]);
        $bulkPutBatch = factory(PutawayWarehouseStorageBatch::class)->create([
            'source' => WarehouseStorage::SOURCE_RETURN_PLAN_ENTRY,
        ]);
        $bulkPutCommodityBatch = factory(PutawayWarehouseCommodityBatch::class)->create([
            'parent_batch_id' => $bulkPutBatch->id,
            'commodity_id' => $commodity->id,
        ]);
        $bulkStorageBoxItem = factory(WarehouseStorageBoxCommodity::class)->create([
            'commodity_id' => $commodity->id,
            'box_id' => $bulkStorageBox->id,
            'mounted_count' => 0,
            'last_executed_at' => Carbon::now(),
            'storage_batch_id' => $bulkPutBatch->id,
            'container_id' => $bulkWarehouseStorage->container_id,
            'warehouse_id' => $bulkWarehouseStorage->warehouse_id,
            'storage_area' => $bulkWarehouseStorage->storage_area,
            'put_on_at' => Carbon::now()->subDays(90),
            'last_executed_at' => Carbon::now()->subDays(90),
        ]);

        $schedule = Mockery::mock(ScheduleReturnBulkStorageHistory::class)->makePartial();
        $manager = new ReturnBulkStorageHistoryManager($bulkPutCommodityBatch);
        $this->setPrivateValue($manager, 'scheduleService', $schedule);
        $this->setPrivateValue($manager, 'today', Carbon::now());
        $manager->setMeta(['warehouse_id' => 1]);
        $charge = $manager->getStorageCharge();
        $this->assertEquals(0, $charge->price());
    }

    /**
     * @group Unit/Services/Charge/Manager
     * 测试获取旺季附加费
     */
    public function testExtraCharge()
    {
        $commodity = factory(Commodity::class)->create([
            'height' => 100,
            'width' => 100,
            'length' => 100,
        ]);
        $bulkWarehouseStorage = factory(WarehouseStorage::class)->create([
            'warehouse_id' => 1,
            'type' => WarehouseStorage::TYPE_BOX,
            'user_id' => $commodity->user_id,
            'is_transport' => false,
        ]);
        $bulkStorageBox = factory(BulkStorageBox::class)->create([
            'container_id' => $bulkWarehouseStorage->id,
        ]);
        // 创建大宗批次
        $bulkPutBatch = factory(PutawayWarehouseStorageBatch::class)->create([
            'source' => WarehouseStorage::SOURCE_RETURN_PLAN_ENTRY,
        ]);
        $bulkPutCommodityBatch = factory(PutawayWarehouseCommodityBatch::class)->create([
            'parent_batch_id' => $bulkPutBatch->id,
            'commodity_id' => $commodity->id,
        ]);
        factory(WarehouseStorageBoxCommodity::class)->create([
            'commodity_id' => $commodity->id,
            'box_id' => $bulkStorageBox->id,
            'mounted_count' => 1,
            'storage_batch_id' => $bulkPutBatch->id,
            'container_id' => $bulkWarehouseStorage->container_id,
            'warehouse_id' => $bulkWarehouseStorage->warehouse_id,
            'storage_area' => $bulkWarehouseStorage->storage_area,
            'put_on_at' => Carbon::now()->subDays(400),
            'last_executed_at' => Carbon::now()->subDays(100),
        ]);
        factory(WarehouseStorageHistory::class)->create([
            'container_id' => $bulkWarehouseStorage->id,
            'user_id' => $commodity->user_id,
            'released_at' => null,
            'last_executed_at' => null,
            'type' => 'box',
        ]);
        $schedule = Mockery::mock(ScheduleReturnBulkStorageHistory::class)->makePartial();
        $schedule->shouldReceive('getScheduleDate')->andReturn(Carbon::now()->format('Y-m-d'));

        $manager = new ReturnBulkStorageHistoryManager($bulkPutCommodityBatch);
        // 设置旺季附加费收费时间
        $this->setPrivateValue($manager, 'busyTime', [Carbon::now()->subDay(), Carbon::now()->addDay()]);
        $this->setPrivateValue($manager, 'scheduleService', $schedule);
        $this->setPrivateValue($manager, 'today', Carbon::now());
        $manager->setMeta(['warehouse_id' => 1]);
        $charge = $manager->extraCharge();
        $this->assertEquals(0.1, $charge->price());
    }
}
