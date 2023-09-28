<?php

namespace Tests\Unit\Services\Charge\Manager;

use App\Commodity;
use App\Helper;
use Mockery;
use App\User;
use Tests\FeatureTestCase;
use Database\Seeders\TestingSeeder;
use App\Services\Charge\Manager\CommodityStorageManager;
use App\Services\Charge\Schedule\ScheduleCommodityStorage;
use App\WarehousesStorageCommodity;
use Carbon\Carbon;

class CommodityStorageManagerTest extends FeatureTestCase
{
    public function setUp(): void
    {
        parent::setUp();
        $this->mockUserPanel([]);
        $this->seed(TestingSeeder::class);
        $this->user = User::find(80000);
    }

    /**
     * 获取测试数据
     */
    public function getChargeTestData($name)
    {
        $filePath = 'tests/files/ChargeManager/CommodityStorage.csv';
        $data = Helper::readCsv($filePath);
        return collect($data)->where('name', $name)->toArray();
    }
    /**
     * @group Unit/Services/Charge/Manager
     * 测试获取仓储费
     */
    public function testGetStorageCharge()
    {
        foreach ($this->getChargeTestData('CHARGE_NAME_STORAGE') as $item) {
            $commodity = Mockery::mock(WarehousesStorageCommodity::class)->makePartial();
            $schedule = Mockery::mock(ScheduleCommodityStorage::class)->makePartial();
            $storageCommodity = Mockery::mock(Commodity::class)->makePartial();
            $schedule->shouldReceive('getScheduleDate')->andReturn(Carbon::now()->format('Y-m-d'));
            $commodity->shouldReceive('getStorageChargeDiscount')->andReturn($item['discount']);
            $commodity->shouldReceive('putOnDays')->andReturn($item['put_on_days']);
            $commodity->last_excuted_at = Carbon::today()->subDays(3);
            $commodity->currency = $item['currency'];
            $commodity->mounted_count = $item['mounted_count'];
            $commodity->warehouse_id = 1;
            $storageCommodity->user_id = 80000;
            $storageCommodity->weight = $item['weight'];
            $storageCommodity->length = $item['length'];
            $storageCommodity->width = $item['width'];
            $storageCommodity->height = $item['height'];
            $this->assertEquals($item['commodity_type'], $storageCommodity->getCommodityType());
            $this->assertEquals($item['commodity_volume'], round($storageCommodity->volume('m', 4), 4));
            $commodity->commodity = $storageCommodity;
            $manager = new CommodityStorageManager($commodity);
            $this->setPrivateValue($manager, 'scheduleService', $schedule);
            $charge = $manager->getStorageCharge();
            $this->assertEquals($item['charge_base'], $charge->price());
        }
    }
    /**
     * @group Unit/Services/Charge/Manager
     * 测试获取附加费
     */
    public function testExtraCharge()
    {
        foreach ($this->getChargeTestData('CHARGE_NAME_STORAGE_BUSY_SEASON_ADDITIONAL') as $item) {
            $commodity = Mockery::mock(WarehousesStorageCommodity::class)->makePartial();
            $schedule = Mockery::mock(ScheduleCommodityStorage::class)->makePartial();
            $storageCommodity = Mockery::mock(Commodity::class)->makePartial();
            $schedule->shouldReceive('getScheduleDate')->andReturn(Carbon::now()->format('Y-m-d'));
            $commodity->shouldReceive('getStorageBusySeasonAddtionChargeDiscount')->andReturn($item['discount']);
            $commodity->shouldReceive('putOnDays')->andReturn($item['put_on_days']);
            $commodity->last_excuted_at = Carbon::today()->subDays(3);
            $commodity->currency = $item['currency'];
            $commodity->mounted_count = $item['mounted_count'];
            $commodity->warehouse_id = 1;
            $storageCommodity->user_id = 80000;
            $storageCommodity->weight = $item['weight'];
            $storageCommodity->length = $item['length'];
            $storageCommodity->width = $item['width'];
            $storageCommodity->height = $item['height'];
            $this->assertEquals($item['commodity_type'], $storageCommodity->getCommodityType());
            $this->assertEquals($item['commodity_volume'], round($storageCommodity->volume('m', 4), 4));
            $commodity->commodity = $storageCommodity;
            $manager = new CommodityStorageManager($commodity);
            $this->setPrivateValue($manager, 'scheduleService', $schedule);
            $this->setPrivateValue($manager, 'busyTime', [
                Carbon::yesterday(),
                Carbon::tomorrow()
            ]);
            $charge = $manager->extraCharge();
            if ($item['charge_base'] == 0) {
                $this->assertNull($charge);
            } else {
                $this->assertEquals($item['charge_base'], $charge->price());
            }
        }
    }
}
