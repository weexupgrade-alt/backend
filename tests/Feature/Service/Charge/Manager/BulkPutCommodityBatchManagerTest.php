<?php

namespace Tests\Feature\Service\Charge\Manager;

use App\Commodity;
use App\PutawayWarehouseCommodityBatch;
use App\PutawayWarehouseStorageBatch;
use App\WarehouseStorageBox;
use App\WarehouseStorageBoxCommodity;
use App\WarehouseStorageHistory;
use App\WarehouseStorage;
use App\Helper;
use App\Services\Charge\Manager\BulkPutCommodityBatchManager;
use App\Services\Charge\Manager\ChargeManager;
use App\Services\Charge\Manager\PutCommodityBatchManager;
use App\Services\Charge\Schedule\ScheduleBulkPutCommodityBatch;
use App\User;
use App\Warehouse;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Config;
use ReflectionProperty;
use Tests\FeatureTestCase;

class BulkPutCommodityBatchManagerTest extends FeatureTestCase
{
    use DatabaseTransactions;

    private $putCommodityBatch = null;
    private $boxItem = null;

    // 在测试之前，先构建数据
    public function setUp(): void
    {
        parent::setUp();
        $this->mockUserPanel([]);

        factory(Warehouse::class)->create(['id' => 1]);

        $user = factory(User::class)->create();
        $container = factory(WarehouseStorage::class)->create([
            'type' => 'box',
            'user_id' => $user->id,
            'source' => 'bulk_warehouse_entry',
            'storage_area' => Warehouse::AREA_RACK,
            'maxcount' => 1000,
            'is_transport' => false,
        ]);
        $commodity = factory(Commodity::class)->create([
            'user_id' => $user->id,
            'id' => 123,
        ]);

        $putStoragePatch = factory(PutawayWarehouseStorageBatch::class)->create([
            'user_id' => $user->id,
            'warehouse_id' => 1,
        ]);

        $this->putCommodityBatch = factory(PutawayWarehouseCommodityBatch::class)->create([
            'commodity_id' => $commodity->id,
            'parent_batch_id' => $putStoragePatch->id,
        ]);

        $box = factory(WarehouseStorageBox::class)->create([
            'container_id' => $container->id,
        ]);

        $this->boxItem = factory(WarehouseStorageBoxCommodity::class)->create([
            'mounted_count' => 10,
            'deleted_at' => null,
            'box_id' => $box->id,
            'commodity_id' => $commodity->id,
            'storage_batch_id' => $putStoragePatch->id,
            'storage_area' => Warehouse::AREA_RACK,
            'warehouse_id' => $container->warehouse_id,
            'container_id' => $container->container_id,
            'last_executed_at' => null,
        ]);

        factory(WarehouseStorageHistory::class)->create([
            'type' => 'box',
            'source' => 'bulk_warehouse_entry',
            'container_id' => $container->id,
            'released_at' => null,
        ]);
    }

    public function testGetStorageCharge()
    {
        $batchManager = new PutCommodityBatchManager($this->putCommodityBatch);
        $batchManager->setMeta(['warehouse_id' => 1]);

        $scheduleServer = \Mockery::mock(ScheduleBulkPutCommodityBatch::class);
        $scheduleServer->shouldReceive('getScheduleDate')->withAnyArgs()->andReturn(date('Y-m-d', strtotime('-1 day')));
        $batchManager->setScheduleService($scheduleServer);
        $chargeItem = $batchManager->getStorageCharge();
        // 断言计费金额 和 本测试算的一样
        $this->assertEquals($chargeItem->base(), $this->getStorageCharge($this->putCommodityBatch->commodity, 1, $this->boxItem));
    }

    private function getStorageCharge($commodity, $warehouse_id, $boxItem)
    {
        $priceTable = WarehouseStorageBoxCommodity::getPriceTable($commodity->user_id, $warehouse_id);
        $bulkDiscount = $commodity->user->getBulkStorageDiscount($warehouse_id);
        $chargeMoney = $this->getBoxItemCharge($boxItem, $commodity, $priceTable, $bulkDiscount);
        if ($chargeMoney > 0) {
            $totalChargeMoney = max(0.01, round($chargeMoney, 2));
        } else {
            $totalChargeMoney = round($chargeMoney, 2);
        }
        return $totalChargeMoney;
    }

    private function getBoxItemCharge($boxItem, $commodity, $priceTable, $bulkDiscount)
    {
        // 货型
        $commodityType = $commodity->getCommodityType();
        // 库龄
        $putOnDays = $boxItem->putOnDays();
        // 获取当前库龄所处的价格区间
        $putOnDayRange = $boxItem->getCurrentPrice($priceTable, true);
        // 库存
        $count = $boxItem->mounted_count;

        // 体积换算 cm转换成m. 精度取小数4位
        $originVolume = sprintf("%f", $commodity->volume('m', 4));
        //体积计算，不足0.001立方米按0.001立方米计算
        $volume = ceil($originVolume * 1000) / 1000;
        // 计算总体积 ，精度也是按照 0.001 立方米计算
        $totalVolume = ceil($volume * $count * 1000) / 1000;
        //这里的价格计算都要保持足够精度，留待合并
        $originPrice = $boxItem->getCurrentPrice($priceTable);
        $charge = $originPrice * $totalVolume;
        $discount = $boxItem->getStorageChargeDiscountByPath($bulkDiscount, $commodityType, $putOnDays);
        return ChargeManager::countMoneyByDiscount($charge, $discount, 6);
    }

    /**
     * 测试旺季附加费
     */
    public function testExtraCharge()
    {
        $batchManager = new PutCommodityBatchManager($this->putCommodityBatch);
        $batchManager->setMeta(['warehouse_id' => 1]);

        $scheduleServer = \Mockery::mock(ScheduleBulkPutCommodityBatch::class);
        $scheduleServer->shouldReceive('getScheduleDate')->withAnyArgs()->andReturn(date('Y-m-d', strtotime('-1 day')));
        $batchManager->setScheduleService($scheduleServer);

        // 把 $batchManager 的 busyTime 属性改成 2022-01-01 到 2099-01-01
        Config::set('charge_manager', [
            'busyTime' => [
                '2022-01-01 00:00:00',
                '2099-01-01 23:59:59'
            ]
        ]);
        //$busyTime = new ReflectionProperty(PutCommodityBatchManager::class, 'busyTime');
        //$busyTime->setAccessible(true);
        //$busyTime->setValue($batchManager, ['2022-01-01 00:00:00', '2099-01-01 23:59:59']);
        $extra = $batchManager->extraCharge();
        $this->assertEquals($extra->base(), $this->getExtraCharge($this->putCommodityBatch->commodity));
    }

    private function getExtraCharge($commodity)
    {
        $priceTable = WarehouseStorageBoxCommodity::getPriceTable($commodity->user_id, 1);
        $originPrice = $this->boxItem->getCurrentPrice($priceTable);
        //处于免租期内，无旺季附加费
        if ($originPrice <= 0) {
            return 0;
        }

        $count = $this->boxItem->mounted_count;
        $originVolume = sprintf("%f", $commodity->volume('m', 4));
        $volume = ceil($originVolume * 1000) / 1000;
        $totalVolume = ceil($volume * $count * 1000) / 1000;
        $charge = 0.1 * $totalVolume;
        $discount = $this->boxItem->getStorageBusySeasonAddtionChargeDiscount();
        return round(ChargeManager::countMoneyByDiscount($charge, $discount, 6), 2);
    }
}
