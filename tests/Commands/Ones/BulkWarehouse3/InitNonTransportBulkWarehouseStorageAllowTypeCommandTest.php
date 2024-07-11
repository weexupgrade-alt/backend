<?php

namespace Tests\Commands\Ones\BulkWarehouse3;

use App\BulkCommodity;
use App\BulkWarehouseStorage;
use App\User;
use Database\Seeders\TestingSeeder;
use Tests\FeatureTestCase;

class InitNonTransportBulkWarehouseStorageAllowTypeCommandTest extends FeatureTestCase
{
    private $user = null;

    public function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate');
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
        $user = User::query()->first();
        $this->user = $user;
    }

    /**
     * 初始化大宗非转运储位允许的操作方式 - 成功
     * @test
     * @group feature/commands
     */
    public function testInitNonTransportWarehouseStorageAllowTypeSuccess()
    {
        // 构造 allow_type = 'all' 的转运大宗储位
        for ($i = 0; $i < 10; $i++) {
            $bulkCommodity = factory(BulkCommodity::class)->create([
                'user_id' => $this->user->id
            ]);
            factory(BulkWarehouseStorage::class)->create([
                'warehouse_id' => 1,
                'user_id' => $this->user->id,
                'commodity_id' => $bulkCommodity->id,
                'type' => BulkWarehouseStorage::TYPE_BOX,
                'source' => BulkWarehouseStorage::SOURCE_SCATTERED_PUT_AWAY,
                'is_transport' => false,
                'allow_type' => 'all',
            ]);
        }

        // 执行初始化脚本
        $this->artisan('ones:bulkWarehouse3:init-non-transport-bulk-warehouse-storageAllowType')->assertSuccessful();

        // 测试回滚
        $this->artisan('ones:bulkWarehouse3:init-non-transport-bulk-warehouse-storageAllowType --rollback=1')->assertSuccessful();
    }
}
