<?php

namespace Tests\Commands\Ones;

use App\AdminRole;
use App\AdminRolePermission;
use App\AdminUser;
use App\BulkCommodity;
use App\Commodity;
use App\Helper;
use App\Models\WarehouseStorageTask;
use App\User;
use App\Warehouse;
use Database\Seeders\TestingSeeder;
use Exception;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\FeatureTestCase;

class CreateCommodityForChangeTypeCommandTest extends FeatureTestCase
{
    use WithFaker;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);

        $user = User::query()->first();
        $this->user = $user;
    }

    public function testHandle()
    {
        // 小转大，大宗不存在的情况
        $CommodityToBulkNotExist = factory(WarehouseStorageTask::class)->create([
            'status' => $this->faker->randomElement([WarehouseStorageTask::STATUS_STARTING, WarehouseStorageTask::STATUS_DRAFT]),
            'source_type' => WarehouseStorageTask::SOURCE_COMMODITIES_CHANGE_TYPE,
            'commodity_id' => factory(Commodity::class)->create([
                'user_id' => $this->user->id,
            ])->id,
        ]);
        $CommodityToBulkNotExist->log()->create([
            'meta' => ['new_barCode' => $this->faker->unique()->numerify('barcode######')],
        ]);

        // 小转大，大宗已存在的情况
        $CommodityToBulkExist = factory(WarehouseStorageTask::class)->create([
            'status' => $this->faker->randomElement([WarehouseStorageTask::STATUS_STARTING, WarehouseStorageTask::STATUS_DRAFT]),
            'source_type' => WarehouseStorageTask::SOURCE_COMMODITIES_CHANGE_TYPE,
            'commodity_id' => factory(Commodity::class)->create([
                'user_id' => $this->user->id,
            ])->id,
        ]);
        $CommodityToBulkExist->log()->create([
            'meta' => ['new_barCode' => $this->faker->unique()->numerify('barcode######')],
        ]);
        factory(BulkCommodity::class)->create([
            'user_id' => $this->user->id,
            'barCode' => $CommodityToBulkExist->log->meta['new_barCode'],
        ]);

        // 大转小，小包不存在的情况
        $bulkNotExist = factory(BulkCommodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        $BulkToCommodityNotExist = factory(WarehouseStorageTask::class)->create([
            'status' => $this->faker->randomElement([WarehouseStorageTask::STATUS_STARTING, WarehouseStorageTask::STATUS_DRAFT]),
            'source_type' => $this->faker->randomElement([WarehouseStorageTask::SOURCE_BULK_COMMODITY_CHANGE_TYPE, WarehouseStorageTask::SOURCE_RETURN_PLAN_COMMODITY_CHANGE_TYPE]),
            'commodity_id' => $bulkNotExist->id,
        ]);

        // 大转小，小包存在的情况
        $bulkCommodity = factory(BulkCommodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        $BulkToCommodityExist = factory(WarehouseStorageTask::class)->create([
            'status' => $this->faker->randomElement([WarehouseStorageTask::STATUS_STARTING, WarehouseStorageTask::STATUS_DRAFT]),
            'source_type' => $this->faker->randomElement([WarehouseStorageTask::SOURCE_BULK_COMMODITY_CHANGE_TYPE, WarehouseStorageTask::SOURCE_RETURN_PLAN_COMMODITY_CHANGE_TYPE]),
            'commodity_id' => $bulkCommodity->id,
        ]);
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
            'SKU' => $bulkCommodity->SKU
        ]);

        $this->artisan('create:commodity-for-change-type')->assertSuccessful();

        // 断言已存在的对应商品，不需要创建
        $logPath = storage_path('logs/create-commodity-for-change-type.log');
        $this->assertFileExists($logPath);
        $logContent = file_get_contents($logPath);
        $this->assertStringContainsString("条码为 {$CommodityToBulkExist->log->meta['new_barCode']} 的大宗商品已存在，无需创建", $logContent);
        $this->assertStringContainsString("SKU为 {$bulkCommodity->SKU} 的小包商品已存在，无需创建", $logContent);

        // 断言不存在的商品，会创建
        $this->assertStringContainsString("开始创建条码为 {$CommodityToBulkNotExist->log->meta['new_barCode']} 的大宗商品", $logContent);
        $this->assertStringContainsString("开始创建SKU为 {$bulkNotExist->SKU} 的小包商品", $logContent);
        $this->assertTrue(BulkCommodity::where('barCode', $CommodityToBulkNotExist->log->meta['new_barCode'])->exists());
        $this->assertTrue(Commodity::where('SKU', $bulkNotExist->SKU)->exists());
    }
}
