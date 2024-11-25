<?php

namespace Tests\Unit\Models;

use App\Commodity;
use App\CommodityWarehouse;
use App\Models\WarehouseStorageCommodityBacklog;
use App\Models\WarehouseStorageTask;
use App\WarehouseStorageBox;
use App\User;
use App\Warehouse;
use App\WarehouseCommoditiesArea;
use App\WarehouseStorage;
use App\WarehouseStorageBoxCommodity;
use Database\Seeders\TestingSeeder;
use Tests\FeatureTestCase;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Foundation\Testing\DatabaseTransactions;

class WarehousesStorageCommodityTest extends FeatureTestCase
{
    use DatabaseTransactions;
    use WithFaker;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
        $this->mockMessageServer();
        $user = User::query()->first();
        $this->user = $user;
    }

    /**
     * 测试当修改批次库存，超过储位最大库存时，应当会抛出异常
     */
    public function testBiggerThanContainerMaxCount()
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        $container = factory(WarehouseStorage::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'release_at' => null,
            'storage_area' => Warehouse::AREA_RACK,
            'maxcount' => 100
        ]);
        $box = factory(WarehouseStorageBox::class)->create([
            'container_id' => $container->id,
        ]);
        $batch = factory(WarehouseStorageBoxCommodity::class)->create([
            'count' => 100,
            'mounted_count' => 100,
            'user_id' => $this->user->id,
            'commodity_id' => $commodity->id,
            'container_id' => $container->container_id,
            'warehouse_id' => 1,
            'released_at' => null,
            'storage_area' => Warehouse::AREA_RACK,
            'box_id' => $box->id,
        ]);
        $batch->mounted_count = 201;
        $this->expectException(\Exception::class);
        $batch->save();
    }
    /***
     * 测试获取储位折扣函数
     */
    public function testGetStorageChargeDiscount()
    {
        $mockDiscount = [ // mock 面板返回的折扣值
            'T_LRG' => [
                '(0-30' => sprintf("%.2f", mt_rand() / mt_getrandmax()),
                '(30-60' => sprintf("%.2f", mt_rand() / mt_getrandmax()),
                "(60-90" => sprintf("%.2f", mt_rand() / mt_getrandmax()),
                "(90-120" => sprintf("%.2f", mt_rand() / mt_getrandmax()),
                "(120-180" => sprintf("%.2f", mt_rand() / mt_getrandmax()),
                "(180-360" => sprintf("%.2f", mt_rand() / mt_getrandmax()),
                "(360-99999999999)" => sprintf("%.2f", mt_rand() / mt_getrandmax()),
            ],
            'T_STD' => [
                '(0-30' => sprintf("%.2f", mt_rand() / mt_getrandmax()),
                '(30-60' => sprintf("%.2f", mt_rand() / mt_getrandmax()),
                "(60-90" => sprintf("%.2f", mt_rand() / mt_getrandmax()),
                "(90-120" => sprintf("%.2f", mt_rand() / mt_getrandmax()),
                "(120-180" => sprintf("%.2f", mt_rand() / mt_getrandmax()),
                "(180-360" => sprintf("%.2f", mt_rand() / mt_getrandmax()),
                "(360-99999999999)" => sprintf("%.2f", mt_rand() / mt_getrandmax()),
            ],
            'T_Oversize' => [
                '(0-30' => sprintf("%.2f", mt_rand() / mt_getrandmax()),
                '(30-60' => sprintf("%.2f", mt_rand() / mt_getrandmax()),
                "(60-90" => sprintf("%.2f", mt_rand() / mt_getrandmax()),
                "(90-120" => sprintf("%.2f", mt_rand() / mt_getrandmax()),
                "(120-180" => sprintf("%.2f", mt_rand() / mt_getrandmax()),
                "(180-360" => sprintf("%.2f", mt_rand() / mt_getrandmax()),
                "(360-99999999999)" => sprintf("%.2f", mt_rand() / mt_getrandmax()),
            ],
        ];
        $this->mockUserPanel([], ['getDiscount' => ['return' => $mockDiscount]]);
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        $container = factory(WarehouseStorage::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'release_at' => null,
            'storage_area' => Warehouse::AREA_RACK,
            'maxcount' => 100
        ]);
        $box = factory(WarehouseStorageBox::class)->create([
            'container_id' => $container->id,
        ]);
        $batch = factory(WarehouseStorageBoxCommodity::class)->create([
            'count' => 100,
            'mounted_count' => 100,
            'user_id' => $commodity->user->id,
            'commodity_id' => $commodity->id,
            'container_id' => $container->container_id,
            'warehouse_id' => 1,
            'released_at' => null,
            'storage_area' => Warehouse::AREA_RACK,
            'box_id' => $box->id,
        ]);
        $commodityType = $commodity->getCommodityType();
        // 库龄时间
        $putOnDaysList = [30, 60, 90, 120, 180, 360, 9999];
        foreach ($putOnDaysList as $idx => $putOnDays) {
            $discount = $batch->getStorageChargeDiscount($commodityType, $putOnDays);
            $range = array_keys($mockDiscount[$commodityType])[$idx];
            $this->assertEquals($discount, $mockDiscount[$commodityType][$range]);
        }
    }
    /***
     * 测试获取储位折扣函数空
     */
    public function testGetStorageChargeDiscountNull()
    {
        $this->mockUserPanel();
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        $container = factory(WarehouseStorage::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'release_at' => null,
            'storage_area' => Warehouse::AREA_RACK,
            'maxcount' => 100
        ]);
        $box = factory(WarehouseStorageBox::class)->create([
            'container_id' => $container->id,
        ]);
        $batch = factory(WarehouseStorageBoxCommodity::class)->create([
            'count' => 100,
            'mounted_count' => 100,
            'user_id' => $commodity->user->id,
            'commodity_id' => $commodity->id,
            'container_id' => $container->container_id,
            'warehouse_id' => 1,
            'released_at' => null,
            'storage_area' => Warehouse::AREA_RACK,
            'box_id' => $box->id,
        ]);
        $commodityType = $commodity->getCommodityType();
        // 库龄时间
        $putOnDaysList = [30, 60, 90, 120, 180, 360, 9999];
        foreach ($putOnDaysList as $idx => $putOnDays) {
            $discount = $batch->getStorageChargeDiscount($commodityType, $putOnDays);
            $this->assertNull($discount);
        }
    }
}
