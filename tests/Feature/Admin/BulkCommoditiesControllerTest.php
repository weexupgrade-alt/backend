<?php

namespace Tests\Feature\Admin;

use App\BulkCommodity;
use App\BulkCommodityWarehouse;
use App\BulkStorageBox;
use App\BulkWarehouseInventoryLog;
use App\BulkWarehouseStorage;
use App\InventoryLog;
use App\ReturnPlanEntryError;
use App\User;
use Database\Seeders\AdminUserSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Traits\SignIn;
use Tests\FeatureTestCase;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;

class BulkCommoditiesControllerTest extends FeatureTestCase
{
    use SignIn;
    use WithFaker;

    private $user = null;
    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);

        $user = User::query()->first();
        $user->email_verify = 1;
        $user->confirmed_clause = true;
        $user->save();

        $this->user = $user;
        factory(BulkCommodity::class)->createMany([
            [
                'user_id' => $user->id,
                'barCode' => 'rem',
                'state' => 'enabled',
            ],
        ]);
    }

    /**
     * 测试大宗出入库日志列表
     */
    public function testBulkInventoryLog()
    {
        // 主要为了确保，切换新表，也能正常读取数据
        $log = factory(BulkWarehouseInventoryLog::class)->create([
            'warehouse_id' => 1,
            'change_method' => InventoryLog::CHANGE_METHOD_BULK_RETURN_ERROR_MATCHED,
            'add_quantity' => 1,
            'after_quantity' => 1,
            'commodity_id' => 1,
        ]);

        $this->adminSignIn()
            ->get(route('admin.bulk-commodities.storage-records', [
                'warehouseId' => 1,
            ]))
            ->assertSee($log->id);
    }
}
