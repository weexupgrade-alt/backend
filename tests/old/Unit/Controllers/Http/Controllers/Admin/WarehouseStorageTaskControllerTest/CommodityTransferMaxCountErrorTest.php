<?php

namespace Http\Controllers\Admin\WarehouseStorageTaskControllerTest;

use App\Commodity;
use App\Models\WarehouseStorageTask;
use App\Warehouse;
use App\WarehouseStorage;
use App\WarehouseStorageBox;
use App\WarehouseStorageBoxCommodity;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\old\TestCase;
use Tests\old\Traits\SignIn;

class CommodityTransferMaxCountErrorTest extends TestCase
{
    // 重置数据
    use DatabaseTransactions;

    // 方便登陆
    use SignIn;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mock("user_panel", function ($mock) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
            $mock->shouldReceive('getUser')->withAnyArgs();
            $mock->shouldReceive('getVendorConfig')->withAnyArgs();
            $mock->shouldReceive('pay')->withAnyArgs();
            $mock->shouldReceive('getChargeNames')->withAnyArgs()->andReturn([
                [
                    'key' => 'CHARGE_NAME_SHIPPING',
                    'chinese_name' => 'CHARGE_NAME_SHIPPING',
                    'name' => 'CHARGE_NAME_SHIPPING',
                ],
                [
                    'key' => 'CHARGE_NAME_CHANGE_BARCODE',
                    'chinese_name' => 'CHARGE_NAME_CHANGE_BARCODE',
                    'name' => 'CHARGE_NAME_CHANGE_BARCODE',
                ],
            ]);
        });
        $this->artisan('migrate');
        if (!defined('LARAVEL_START')) {
            define('LARAVEL_START', microtime(true));
        }
    }

    /**
     * @test
     * @group unit-http-admin-warehouse-storage-task-controller-commodity-transfer-max-count-test
     * @group zpc-test-temp
     * @return void
     */
    public function testCommodityTransferMaxCount(): void
    {
        $this->adminSignIn();
        // 整理数据，在商品转移的时候，如果需要转移的商品，大于目标储位数量，那么进行报错
        // 商品
        $commodity = factory(Commodity::class)->create([
            'user_id' => 80000,
        ]);
        // 来源储位
        $formStorage = factory(WarehouseStorage::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'storage_area' => Warehouse::AREA_RACK,
            'maxcount' => 10,
        ]);
        $box = factory(WarehouseStorageBox::class)->create([
            'container_id' => $formStorage->id,
        ]);
        // 目标储位已有10个库存了
        factory(WarehouseStorageBoxCommodity::class)->create([
            'container_id' => $formStorage->container_id,
            'count' => 10,
            'mounted_count' => 10,
            'commodity_id' => $commodity->id,
            'storage_area' => Warehouse::AREA_RACK,
            'user_id' => 80000,
            'warehouse_id' => 1,
            'box_id' => $box->id,
        ]);

        // 目标储位
        $targetStorage = factory(WarehouseStorage::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'storage_area' => Warehouse::AREA_RACK,
            'maxcount' => 10,
        ]);
        $box = factory(WarehouseStorageBox::class)->create([
            'container_id' => $targetStorage->id,
        ]);
        // 目标储位已有5个库存了
        factory(WarehouseStorageBoxCommodity::class)->create([
            'container_id' => $targetStorage->container_id,
            'count' => 5,
            'mounted_count' => 5,
            'commodity_id' => $commodity->id,
            'storage_area' => Warehouse::AREA_RACK,
            'user_id' => 80000,
            'warehouse_id' => 1,
            'box_id' => $box->id,
        ]);

        $this->assertEquals(5, $targetStorage->getTotalMountedCountAttribute());
        $this->assertEquals(10, $formStorage->getTotalMountedCountAttribute());
        // 创建一个商品转移任务，往目标储位转移 超过 5个的商品
        $task = factory(WarehouseStorageTask::class)->create([
            'count' => 6,
            'commodity_id' => $commodity->id,
            'source_type' => 'commodity_transfer',
            'warehouse_id' => 1,
        ]);

        $recommendContainers = WarehouseStorage::getCommodityTransferContainer($commodity->id, 1, Warehouse::AREA_RACK, $formStorage, 'commodity_transfer');
        $task = WarehouseStorageTask::commodityTransferGenerate($commodity->id, 1, $recommendContainers, $formStorage, 'commodity_transfer', 6);
        $task['exist'] = false;

        // 开始进行转移
        try {
            $task->finishCommodityTransfer($targetStorage, Warehouse::AREA_RACK);
        } catch (\Throwable $e) {
            $this->assertEquals("目标储位: {$targetStorage->container_id} 当前容量已超最大容量", $e->getMessage());
        }
    }
}
