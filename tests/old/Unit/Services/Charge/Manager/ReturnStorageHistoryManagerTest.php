<?php

namespace Tests\old\Unit\Services\Charge\Manager;

use App\Commodity;
use App\PutawayWarehouseCommodityBatch;
use App\PutawayWarehouseStorageBatch;
use App\Services\Business\Charge\Manager\ReturnStorageHistoryManager;
use App\Services\Business\Charge\Schedule\ScheduleReturnStorageHistory;
use App\User;
use App\Warehouse;
use App\WarehouseStorage;
use App\WarehouseStorageBox;
use App\WarehouseStorageBoxCommodity;
use App\WarehouseStorageHistory;
use Carbon\Carbon;
use Database\Seeders\TestingSeeder;
use Illuminate\Support\Facades\Config;
use Mockery;
use Tests\old\FeatureTestCase;

class ReturnStorageHistoryManagerTest extends FeatureTestCase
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
        $mock = $this->getMockBuilder(ReturnStorageHistoryManager::class)->disableOriginalConstructor()->setMethods($methods)->getMock();
        foreach ($methods as $methodName) {
            $mock->expects($this->once())->method($methodName);
        }
        $mock->chargeItemsPeriodicallyParallel();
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
        $schedule = Mockery::mock(ScheduleReturnStorageHistory::class)->makePartial();
        $schedule->shouldReceive('getScheduleDate')->andReturn(Carbon::now()->format('Y-m-d'));

        $manager = new ReturnStorageHistoryManager($bulkPutCommodityBatch);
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
        $schedule = Mockery::mock(ScheduleReturnStorageHistory::class)->makePartial();
        $schedule->shouldReceive('getScheduleDate')->andReturn(Carbon::now()->format('Y-m-d'));

        $manager = new ReturnStorageHistoryManager($bulkPutCommodityBatch);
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
        $schedule = Mockery::mock(ScheduleReturnStorageHistory::class)->makePartial();
        $schedule->shouldReceive('getScheduleDate')->andReturn(Carbon::now()->format('Y-m-d'));

        $manager = new ReturnStorageHistoryManager($bulkPutCommodityBatch);
        $this->setPrivateValue($manager, 'scheduleService', $schedule);
        $this->setPrivateValue($manager, 'today', Carbon::now());
        $manager->setMeta(['warehouse_id' => 1]);
        $charge = $manager->getStorageCharge();
        $this->assertEquals(11.81, $charge->price());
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
        $schedule = Mockery::mock(ScheduleReturnStorageHistory::class)->makePartial();
        $schedule->shouldReceive('getScheduleDate')->andReturn(Carbon::now()->format('Y-m-d'));

        $manager = new ReturnStorageHistoryManager($bulkPutCommodityBatch);
        $this->setPrivateValue($manager, 'scheduleService', $schedule);
        $this->setPrivateValue($manager, 'today', Carbon::now());
        $manager->setMeta(['warehouse_id' => $warehouse->id]);
        $charge = $manager->getStorageCharge();
        $this->assertEquals(0.31, $charge->price());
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
        $manager = new ReturnStorageHistoryManager($bulkPutCommodityBatch);
        $this->expectExceptionMessage('last_paid_at was executed in 12 hours.');
        $manager->chargeItemsPeriodically();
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

        $schedule = Mockery::mock(ScheduleReturnStorageHistory::class)->makePartial();
        $manager = new ReturnStorageHistoryManager($bulkPutCommodityBatch);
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
        $schedule = Mockery::mock(ScheduleReturnStorageHistory::class)->makePartial();
        $schedule->shouldReceive('getScheduleDate')->andReturn(Carbon::now()->format('Y-m-d'));

        $manager = new ReturnStorageHistoryManager($bulkPutCommodityBatch);
        // 设置旺季附加费收费时间
        Config::set('charge_manager', [
            'busyTime' => [
                Carbon::yesterday(),
                Carbon::tomorrow()
            ]
        ]);
        $this->setPrivateValue($manager, 'scheduleService', $schedule);
        $this->setPrivateValue($manager, 'today', Carbon::now());
        $manager->setMeta(['warehouse_id' => 1]);
        $charge = $manager->extraCharge();
        $this->assertEquals(0.1, $charge->price());
    }

    /**
     * @group Unit/Services/Charge/Manager
     * 测试从用户面板获取仓储费
     */
    public function testGetStorageChargeFromUserPanel()
    {
        $commodity = factory(Commodity::class)->create();
        $warehouseStorage = factory(WarehouseStorage::class)->create([
            'warehouse_id' => 1,
            'type' => WarehouseStorage::TYPE_BOX,
            'user_id' => $commodity->user_id,
            'is_transport' => false,
        ]);
        $storageBox = factory(WarehouseStorageBox::class)->create([
            'container_id' => $warehouseStorage->id,
        ]);
        $putBatch = factory(PutawayWarehouseStorageBatch::class)->create([
            'source' => WarehouseStorage::SOURCE_RETURN_PLAN_ENTRY,
        ]);
        $putCommodityBatch = factory(PutawayWarehouseCommodityBatch::class)->create([
            'parent_batch_id' => $putBatch->id,
            'commodity_id' => intval($commodity->id),
        ]);

        factory(WarehouseStorageBoxCommodity::class)->create([
            'commodity_id' => $commodity->id,
            'box_id' => $storageBox->id,
            'mounted_count' => 1,
            'storage_batch_id' => $putBatch->id,
            'container_id' => $warehouseStorage->container_id,
            'warehouse_id' => $warehouseStorage->warehouse_id,
            'storage_area' => $warehouseStorage->storage_area,
            'put_on_at' => Carbon::now()->subDays(400),
            'last_executed_at' => Carbon::now()->subDays(100),
        ]);
        factory(WarehouseStorageHistory::class)->create([
            'container_id' => $warehouseStorage->id,
            'user_id' => $commodity->user_id,
            'released_at' => null,
            'last_executed_at' => null,
            'type' => 'box',
        ]);
        $schedule = Mockery::mock(ScheduleReturnStorageHistory::class)->makePartial();
        $schedule->shouldReceive('getScheduleDate')->andReturn(Carbon::now()->format('Y-m-d'));

        $manager = new ReturnStorageHistoryManager($putCommodityBatch);
        $this->setPrivateValue($manager, 'scheduleService', $schedule);
        $this->setPrivateValue($manager, 'today', Carbon::now());
        $manager->setMeta(['warehouse_id' => 1]);
        $charge = $manager->chargeItemsPeriodically();
        $this->assertEmpty($charge);
    }
}
