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
use App\WarehouseStorageBoxCommodity;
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
     * @group Unit/Services/Charge/Manager
     * 测试周期扣费调用的费用
     */
    public function testChargeItemsPeriodically()
    {
        $methods = [
            'getStorageCharge',
            'extraCharge',
        ];
        $commodity = Mockery::mock(WarehouseStorageBoxCommodity::class)->makePartial();
        $storageCommodity = Mockery::mock(Commodity::class)->makePartial();
        $storageCommodity->user_id = 80000;
        $commodity->commodity = $storageCommodity;
        $mock = $this->getMockBuilder(CommodityStorageManager::class)
                ->setMethods($methods)
                ->setConstructorArgs([$commodity])
                ->getMock();
        foreach ($methods as $methodName) {
            $mock->expects($this->once())->method($methodName);
        }
        $mock->chargeItemsPeriodically();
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
     * 测试获取仓储费异常
     */
    public function testGetStorageChargeExceptionInTwelveHours()
    {
        $commodity = Mockery::mock(WarehouseStorageBoxCommodity::class)->makePartial();
        $commodity->last_executed_at = Carbon::now();
        $manager = new CommodityStorageManager($commodity);
        $this->expectExceptionMessage('last_paid_at was executed in 12 hours.');
        $manager->getStorageCharge();
    }
    /**
     * @group Unit/Services/Charge/Manager
     * 测试获取仓储费异常
     */
    public function testGetStorageChargeExceptionInAlreadyReleased()
    {
        $commodity = Mockery::mock(WarehouseStorageBoxCommodity::class)->makePartial();
        $commodity->released_at = Carbon::now();
        $manager = new CommodityStorageManager($commodity);
        $this->expectExceptionMessage('released_at commodity storage found.');
        $manager->getStorageCharge();
    }
}
