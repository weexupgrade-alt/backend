<?php

namespace Tests\Unit\Services\Charge\Manager;

use App\BulkStorageHistory;
use App\BulkWarehouseStorage;
use App\Helper;
use App\RangeMatcher;
use App\Services\Charge\Manager\BulkTransportStorageHistoryManager;
use App\Warehouse;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\TestCase;

class BulkTransportStorageHistoryManagerTest extends TestCase
{
    use DatabaseTransactions;
    use WithFaker;

    /**
     * @test
     * @group Unit/Services
     * 验证根据仓龄获取到的租金是否正确
     */
    public function itSuccessCalculateChargePrBoxPrice()
    {
        // 首先验证价格文件是否存在
        $this->assertFileExists(config_path() . '/storage/price_table/bulk_storage_transport_histories.csv');

        // 其次创建测试数据
        $userId = 80000;
        $warehouse = factory(Warehouse::class)->create();
        $bulkWarehouseStorage = factory(BulkWarehouseStorage::class)->create([
            'warehouse_id' => $warehouse->id,
            'user_id' => $userId,
        ]);
        $bulkStorageHistoryParams = [
            'container_id' => $bulkWarehouseStorage->id,
            'type' => 'transport_box',
            'next_paid_at' => Carbon::now(),
            'user_id' => $userId,
            'released_at' => null
        ];

        // 方便做测试数据
        $funcGetChargePrice = function ($held_at) use ($bulkStorageHistoryParams) {
            $bulkStorageHistoryParams['held_at'] = $held_at;
            $bulkStorageHistory = factory(BulkStorageHistory::class)->create($bulkStorageHistoryParams);
            // 价格表配置文件
            $priceTableFilePath = config_path() . '/storage/price_table/bulk_storage_transport_histories.csv';
            $priceTable = ["price_table" => Helper::readCsv($priceTableFilePath)];
            $originPrice = 0;
            foreach ($priceTable["price_table"] as $record) {
                $dayRange = $record['days'];

                $mather = new RangeMatcher($dayRange);

                if ($mather->matching($bulkStorageHistory->putOnDays())) {
                    return $record['default'];
                }
            }
            return $originPrice;
        };

        // 不带注释的为边界测试，测试边界值是否符合预期
        $arrDayAndPrice = [
            0 => 0,         // 默认当天的入库时间，判断 0 < at <= 30
            30 => 0,
            40 => 0.1,      // 判断 30 < at <= 60 这里拿入库40天时间来判断
            60 => 0.1,
            70 => 0.1,      // 判断 60 < at <= 90 这里拿 入库70天时间来判断
            90 => 0.1,
            100 => 0.15,    // 判断 90 < at <= 120 这里拿 入库100天时间来判断
            120 => 0.15,
            150 => 0.18,    // 判断 120 < at <= 180 这里拿 入库150天时间来判断
            180 => 0.18,
            200 => 0.3,     // 判断 180 < at <= 360 这里拿 入库200天时间来判断
            360 => 0.3,
            400 => 1,       // 判断 360 < at  这里拿入库400天时间来判断
        ];
        foreach ($arrDayAndPrice as $day => $price) {
            $chargePrice = $funcGetChargePrice(Carbon::now()->startOfDay()->subDays($day === 0 ? 0 : $day - 1));
            $this->assertEquals($price, floatval($chargePrice));
        }
    }
}
