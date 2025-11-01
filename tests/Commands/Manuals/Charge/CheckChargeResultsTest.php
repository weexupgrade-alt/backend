<?php

namespace Tests\Commands\Manuals\Charge;

use App\Commodity;
use App\CommodityWarehouse;
use App\Console\Commands\ScatterImportCommand;
use App\Console\Commands\Manuals\Charge\CheckChargeResults;
use App\OrderItem;
use App\OutboundOrder;
use App\Services\Business\Charge\Schedule\ScheduleServer;
use App\User;
use App\Warehouse;
use App\WarehouseInventoryLog;
use App\WarehouseStorage;
use App\WarehouseStorageBox;
use App\WarehouseStorageBoxCommodity;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\Console\Output\ConsoleOutput;
use Tests\FeatureTestCase;

class CheckChargeResultsTest extends FeatureTestCase
{
    use DatabaseTransactions;
    use WithFaker;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
        $user = User::query()->first();
        $this->user = $user;
    }

    /**
     * @group testCheckChargeSchedulesIsUnfinishedAndReCheck
     * @return void
     */
    public function testCheckChargeSchedulesIsUnfinishedAndReCheck()
    {
        $checkTypes = [
            ScheduleServer::TYPE_COMMODITY_STORAGE,
            ScheduleServer::TYPE_RETURN_BULK_STORAGE_HISTORY,
            ScheduleServer::TYPE_BULK_TRANSPORT_STORAGE_HISTORY,
        ];
        $unfinishedTypes = [];
        foreach ($checkTypes as $type) {
            $unfinishedTypes[$type] = $this->faker->numberBetween(10, 100);
        }
        $this->cacheClean($checkTypes);

        $checkChargeResults = new CheckChargeResults();
        //第一次执行，返回 true 存在未完成数，需要重新执行检查
        $check = $checkChargeResults->checkChargeSchedulesIsUnfinishedAndReCheck($checkTypes, $unfinishedTypes);
        $this->assertTrue($check);

        //只有第一项发生变化
        $unfinishedTypes[ScheduleServer::TYPE_COMMODITY_STORAGE] = $unfinishedTypes[ScheduleServer::TYPE_COMMODITY_STORAGE] - 1;
        //重新执行一次，应该返回 true，因为未完成数有变化
        $check = $checkChargeResults->checkChargeSchedulesIsUnfinishedAndReCheck($checkTypes, $unfinishedTypes);
        $this->assertTrue($check);

        //全部都有变化
        foreach ($checkTypes as $type) {
            $unfinishedTypes[$type] = $unfinishedTypes[$type] - 1;
        }
        //重新执行一次，应该返回 true，因为未完成数有变化
        $check = $checkChargeResults->checkChargeSchedulesIsUnfinishedAndReCheck($checkTypes, $unfinishedTypes);
        $this->assertTrue($check);

        //重新执行一次，应该返回 false，因为未完成数没有变化
        $check = $checkChargeResults->checkChargeSchedulesIsUnfinishedAndReCheck($checkTypes, $unfinishedTypes);
        $this->assertFalse($check);

        foreach ($checkTypes as $type) {
            $unfinishedTypes[$type] = 0;
        }
        $this->cacheClean($checkTypes);
        //第一次执行，返回 false，因为未完成数都为0
        $check = $checkChargeResults->checkChargeSchedulesIsUnfinishedAndReCheck($checkTypes, $unfinishedTypes);
        $this->assertFalse($check);

        $this->cacheClean($checkTypes);
        foreach ($checkTypes as $type) {
            $unfinishedTypes[$type] = 100;
        }
        //执行29次，应该都返回true，要重新执行检查
        for ($i = 0; $i < 29; $i++) {
            foreach ($checkTypes as $type) {
                $unfinishedTypes[$type] = $unfinishedTypes[$type] - 1;
            }
            $check = $checkChargeResults->checkChargeSchedulesIsUnfinishedAndReCheck($checkTypes, $unfinishedTypes);
            $this->assertTrue($check);
        }
        foreach ($checkTypes as $type) {
            $unfinishedTypes[$type] = $unfinishedTypes[$type] - 1;
        }
        //第20次应该返回 false，因为最大执行 20次
        $check = $checkChargeResults->checkChargeSchedulesIsUnfinishedAndReCheck($checkTypes, $unfinishedTypes);
        $this->assertFalse($check);
    }

    /**
     * 清理缓存里数据
     * @param $checkTypes
     * @return void
     */
    private function cacheClean($checkTypes): void
    {
        foreach ($checkTypes as $type) {
            $lastUnfinishedCacheKey = "CHECK-CHARGE-RESULTS:" . $type . ":unfinishedCount:" . date('Ymd');
            if (Cache::has($lastUnfinishedCacheKey)) {
                Cache::forget($lastUnfinishedCacheKey);
            }
        }
        $reRunCheckCacheKey = "CHECK-CHARGE-RESULTS:reRunCheck:" . date('Ymd');
        if (Cache::has($reRunCheckCacheKey)) {
            Cache::forget($reRunCheckCacheKey);
        }
    }
}
