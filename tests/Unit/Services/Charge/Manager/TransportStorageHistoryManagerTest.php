<?php

namespace Tests\Unit\Services\Charge\Manager;

use App\Commodity;
use App\Services\Business\Charge\Manager\TransportStorageHistoryManager;
use App\Services\Business\Charge\Schedule\ScheduleTransportStorageHistory;
use App\User;
use App\WarehouseStorage;
use App\WarehouseStorageBox;
use App\WarehouseStorageBoxCommodity;
use App\WarehouseStorageHistory;
use Carbon\Carbon;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\Config;
use Mockery;
use Tests\FeatureTestCase;

// @codingStandardsIgnoreStart
class TransportStorageHistoryManagerTest extends FeatureTestCase
{
    use WithFaker;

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
            'extraCharge',
        ];
        $mock = $this->getMockBuilder(TransportStorageHistoryManager::class)->disableOriginalConstructor()->setMethods($methods)->getMock();
        foreach ($methods as $methodName) {
            $mock->expects($this->once())->method($methodName);
        }
        $mock->chargeItemsPeriodicallyParallel();
    }

    /**
     * @test
     * @group Unit/Services
     * @group zxcasdqwe
     * 验证根据仓龄获取到的租金是否正确
     */
    public function itSuccessCalculateChargePrBoxPrice()
    {
        // 首先验证价格文件是否存在
        $this->assertFileExists(config_path() . '/storage/price_table/bulk_storage_transport_histories.csv');
        $this->assertFileExists(config_path() . '/storage/price_table/bulk_storage_transport_histories_cad.csv');

        // 不带注释的为边界测试，测试边界值是否符合预期
        $arrDayAndPrice = [
            ['day' => 1, 'charge_base' => 0, 'currency' => 'USD'],        // 默认当天的入库时间，判断 0 < at <= 30
            ['day' => 1, 'charge_base' => 0, 'currency' => 'CAD'],
            ['day' => 30, 'charge_base' => 0, 'currency' => 'USD'],
            ['day' => 30, 'charge_base' => 0, 'currency' => 'CAD'],
            ['day' => 40, 'charge_base' => 0.06, 'currency' => 'USD'],      // 判断 30 < at <= 60 这里拿入库40天时间来判断
            ['day' => 40, 'charge_base' => 0.15, 'currency' => 'CAD'],
            ['day' => 60, 'charge_base' => 0.06, 'currency' => 'USD'],
            ['day' => 60, 'charge_base' => 0.15, 'currency' => 'CAD'],
            ['day' => 70, 'charge_base' => 0.1, 'currency' => 'USD'],      // 判断 60 < at <= 90 这里拿 入库70天时间来判断
            ['day' => 70, 'charge_base' => 0.15, 'currency' => 'CAD'],
            ['day' => 90, 'charge_base' => 0.1, 'currency' => 'USD'],
            ['day' => 90, 'charge_base' => 0.15, 'currency' => 'CAD'],
            ['day' => 100, 'charge_base' => 0.15, 'currency' => 'USD'],    // 判断 90 < at <= 120 这里拿 入库100天时间来判断
            ['day' => 100, 'charge_base' => 0.18, 'currency' => 'CAD'],
            ['day' => 120, 'charge_base' => 0.15, 'currency' => 'USD'],
            ['day' => 120, 'charge_base' => 0.18, 'currency' => 'CAD'],
            ['day' => 150, 'charge_base' => 0.18, 'currency' => 'USD'],    // 判断 120 < at <= 180 这里拿 入库150天时间来判断
            ['day' => 150, 'charge_base' => 0.2, 'currency' => 'CAD'],
            ['day' => 180, 'charge_base' => 0.18, 'currency' => 'USD'],
            ['day' => 180, 'charge_base' => 0.2, 'currency' => 'CAD'],
            ['day' => 200, 'charge_base' => 0.3, 'currency' => 'USD'],     // 判断 180 < at <= 360 这里拿 入库200天时间来判断
            ['day' => 200, 'charge_base' => 0.3, 'currency' => 'CAD'],
            ['day' => 360, 'charge_base' => 0.3, 'currency' => 'USD'],
            ['day' => 360, 'charge_base' => 0.3, 'currency' => 'CAD'],
            ['day' => 400, 'charge_base' => 1, 'currency' => 'USD'],       // 判断 360 < at  这里拿入库400天时间来判断
            ['day' => 400, 'charge_base' => 1, 'currency' => 'CAD'],
            ['day' => 99999, 'charge_base' => 1, 'currency' => 'USD'],       // 判断 360 < at  这里拿入库99999天时间来判断
            ['day' => 99999, 'charge_base' => 1, 'currency' => 'CAD'],
        ];
        foreach ($arrDayAndPrice as $item) {
            $bulkStorageHistory = Mockery::mock(WarehouseStorageHistory::class)->makePartial();
            $bulkWarehouseStorage = Mockery::mock(WarehouseStorage::class)->makePartial();
            $bulkWarehouseStorage->warehouse_id = 1;
            $bulkStorageHistory->container = $bulkWarehouseStorage;
            $bulkStorageHistory->currency = $item['currency'];
            $bulkStorageHistory->shouldReceive('putOnDays')->andReturn($item['day']);
            $chargePrice = $bulkStorageHistory->getCurrentPrice();
            $this->assertEquals($item['charge_base'], floatval($chargePrice), "TestData:" . json_encode($item));
        }
    }

    /**
     * @group Unit/Services/Charge/Manager
     * 测试获取仓储费
     */
    public function testGetStorageCharge()
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        $this->commodityWarehouseCreateOrUpdate([
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
        ]);
        $bulkWarehouseStorage = factory(WarehouseStorage::class)->create([
            'warehouse_id' => 1,
            'type' => WarehouseStorage::TYPE_TRANSPORT_BOX,
            'user_id' => $commodity->user_id,
        ]);
        $bulkStorageBox = factory(WarehouseStorageBox::class)->create([
            'container_id' => $bulkWarehouseStorage->id,
        ]);
        $bulkStorageBoxItem = factory(WarehouseStorageBoxCommodity::class)->create([
            'commodity_id' => $commodity->id,
            'box_id' => $bulkStorageBox->id,
            'mounted_count' => 1,
            'user_id' => $this->user->id,
            'container_id' => $bulkWarehouseStorage->container_id,
            'warehouse_id' => 1,
            'released_at' => null,
        ]);
        $bulkStorageHistory = factory(WarehouseStorageHistory::class)->create([
            'type' => WarehouseStorage::TYPE_TRANSPORT_BOX,
            'container_id' => $bulkWarehouseStorage->id,
            'user_id' => $commodity->user_id,
            'released_at' => null,
            'last_executed_at' => null,
            'held_at' => Carbon::now()->subDays(400),
        ]);
        $schedule = Mockery::mock(ScheduleTransportStorageHistory::class)->makePartial();
        $schedule->shouldReceive('getScheduleDate')->andReturn(Carbon::now()->format('Y-m-d'));
        $manager = new TransportStorageHistoryManager($bulkStorageHistory);
        $this->setPrivateValue($manager, 'scheduleService', $schedule);
        $manager->setMeta(['warehouse_id' => 1]);
        $charge = $manager->getStorageCharge();
        $this->assertEquals(1, $charge->price());
    }

    /**
     * @group Unit/Services/Charge/Manager
     * 测试获取仓储费异常
     */
    public function testGetStorageChargeExceptionInTwelveHours()
    {
        $bulkWarehouseStorage = factory(WarehouseStorage::class)->create([
            'warehouse_id' => 1,
            'type' => WarehouseStorage::TYPE_TRANSPORT_BOX,
            'user_id' => $this->user->id,
        ]);
        $bulkStorageHistory = factory(WarehouseStorageHistory::class)->create([
            'type' => WarehouseStorage::TYPE_TRANSPORT_BOX,
            'container_id' => $bulkWarehouseStorage->id,
            'user_id' => $this->user->id,
            'released_at' => null,
            'last_executed_at' => Carbon::now(),
            'held_at' => Carbon::now()->subDays(400),
        ]);
        $manager = new TransportStorageHistoryManager($bulkStorageHistory);
        $this->expectExceptionMessage('last_paid_at was executed in 12 hours.');
        $manager->chargeItemsPeriodically();
    }

    /**
     * @group Unit/Services/Charge/Manager
     * 测试获取仓储费异常
     */
    public function testGetStorageChargeExceptionAlreadyReleased()
    {
        $bulkWarehouseStorage = factory(WarehouseStorage::class)->create([
            'warehouse_id' => 1,
            'type' => WarehouseStorage::TYPE_TRANSPORT_BOX,
            'user_id' => $this->user->id,
        ]);
        $bulkStorageHistory = factory(WarehouseStorageHistory::class)->create([
            'type' => WarehouseStorage::TYPE_TRANSPORT_BOX,
            'container_id' => $bulkWarehouseStorage->id,
            'user_id' => $this->user->id,
            'released_at' => Carbon::now(),
            'last_executed_at' => null,
            'held_at' => Carbon::now()->subDays(400),
        ]);
        $manager = new TransportStorageHistoryManager($bulkStorageHistory);
        $this->expectExceptionMessage('released_at bulk storage found..');
        $manager->getStorageCharge();
    }

    /**
     * @group Unit/Services/Charge/Manager
     * 测试非转运获取仓储费异常
     */
    public function testGetStorageChargeExceptionIsTransport()
    {
        $bulkWarehouseStorage = factory(WarehouseStorage::class)->create([
            'warehouse_id' => 1,
            'type' => WarehouseStorage::TYPE_BOX,
            'user_id' => $this->user->id,
        ]);
        $bulkStorageHistory = factory(WarehouseStorageHistory::class)->create([
            'type' => WarehouseStorage::TYPE_BOX,
            'container_id' => $bulkWarehouseStorage->id,
            'user_id' => $this->user->id,
            'released_at' => Carbon::now(),
            'last_executed_at' => null,
            'held_at' => Carbon::now()->subDays(400),
        ]);
        $this->expectExceptionMessage('Bulk storage charge of box must be from transport container.');
        $manager = new TransportStorageHistoryManager($bulkStorageHistory);
    }

    /**
     * @group Unit/Services/Charge/Manager
     * 测试获取附加费
     */
    public function testExtraCharge()
    {
        $testList = [
            ['charge_base' => 0.1, 'discount' => 1, 'boxes_count' => 1],
            ['charge_base' => 10, 'discount' => 1, 'boxes_count' => 100],
            ['charge_base' => 50, 'discount' => 0.5, 'boxes_count' => 1000]
        ];
        foreach ($testList as $item) {
            $bulkStorageHistory = Mockery::mock(WarehouseStorageHistory::class)->makePartial();
            $bulkStorageHistory->shouldReceive('isTransport')->andReturn(true);
            $bulkStorageHistory->shouldReceive('getStorageBusySeasonAddtionChargeDiscount')->andReturn($item['discount']);
            $boxIds = collect(array_fill(0, $item['boxes_count'], 1));
            $manager = new TransportStorageHistoryManager($bulkStorageHistory);
            Config::set('charge_manager', [
                'busyTime' => [
                    Carbon::yesterday(),
                    Carbon::tomorrow()
                ]
            ]);
            $this->setPrivateValue($manager, 'boxIds', $boxIds);
            $manager->setMeta(['warehouse_id' => 1]);
            $charge = $manager->extraCharge();
            $this->assertEquals($item['charge_base'], $charge->price(), "TestData:" . json_encode($item));
        }
    }

    /**
     * @group Unit/Services/Charge/Manager
     * 测试从用户面板获取仓储费
     */
    public function testGetStorageChargeFromUserPanel()
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        $this->commodityWarehouseCreateOrUpdate([
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
        ]);
        $bulkWarehouseStorage = factory(WarehouseStorage::class)->create([
            'warehouse_id' => 1,
            'type' => WarehouseStorage::TYPE_TRANSPORT_BOX,
            'user_id' => $commodity->user_id,
        ]);
        $bulkStorageBox = factory(WarehouseStorageBox::class)->create([
            'container_id' => $bulkWarehouseStorage->id,
        ]);
        factory(WarehouseStorageBoxCommodity::class)->create([
            'commodity_id' => $commodity->id,
            'box_id' => $bulkStorageBox->id,
            'mounted_count' => 1,
            'user_id' => $this->user->id,
            'container_id' => $bulkWarehouseStorage->container_id,
            'warehouse_id' => 1,
            'released_at' => null,
        ]);
        $bulkStorageHistory = factory(WarehouseStorageHistory::class)->create([
            'type' => WarehouseStorage::TYPE_TRANSPORT_BOX,
            'container_id' => $bulkWarehouseStorage->id,
            'user_id' => $commodity->user_id,
            'released_at' => null,
            'last_executed_at' => null,
            'held_at' => Carbon::now()->subDays(400),
        ]);
        $schedule = Mockery::mock(ScheduleBulkTransportStorageHistory::class)->makePartial();
        $schedule->shouldReceive('getScheduleDate')->andReturn(Carbon::now()->format('Y-m-d'));
        $manager = new BulkTransportStorageHistoryManager($bulkStorageHistory);
        $this->setPrivateValue($manager, 'scheduleService', $schedule);
        $manager->setMeta(['warehouse_id' => 1]);
        $charge = $manager->chargeItemsPeriodically();
        $this->assertEmpty($charge);
    }
}
// @codingStandardsIgnoreEnd
