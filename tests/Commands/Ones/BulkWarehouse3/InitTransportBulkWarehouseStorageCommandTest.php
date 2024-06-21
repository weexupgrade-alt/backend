<?php

namespace Tests\Commands\Ones\BulkWarehouse3;

use App\BulkCommodity;
use App\BulkStorageBox;
use App\BulkStorageBoxItem;
use App\BulkWarehousesPutStorageBatch;
use App\BulkWarehouseStorage;
use App\User;
use Database\Seeders\TestingSeeder;
use Tests\FeatureTestCase;

class InitTransportBulkWarehouseStorageCommandTest extends FeatureTestCase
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
     * 初始化大宗转运储位 - 成功
     * @test
     * @group feature/commands
     */
    public function testInitTransportWarehouseStorageSuccess()
    {
        // 构造没有 is_transport = false,storage_area = null, is_full = true, allow_type = 'all' 的转运大宗储位
        for ($i = 0; $i < 10; $i++) {
            $bulkCommodity = factory(BulkCommodity::class)->create([
                'user_id' => $this->user->id
            ]);
            $container = factory(BulkWarehouseStorage::class)->create([
                'warehouse_id' => 1,
                'user_id' => $this->user->id,
                'type' => BulkWarehouseStorage::TYPE_TRANSPORT_BOX,
                'source' => BulkWarehouseStorage::SOURCE_SCATTERED_PUT_AWAY,
                'is_transport' => false,
                'is_full' => false,
                'storage_area' => null,
            ]);
            $box = factory(BulkStorageBox::class)->create([
                'container_id' => $container->id,
                'storage_area' => null,
            ]);
            factory(BulkStorageBoxItem::class)->create([
                'box_id' => $box->id,
                'commodity_id' => $bulkCommodity->id,
                'mounted_count' => 8,
                'storage_batch_id' => factory(BulkWarehousesPutStorageBatch::class)->create([
                    'warehouse_id' => 1
                ])->id
            ]);
        }

        // 执行初始化脚本
        $this->artisan('ones:bulkWarehouse3:init-transport-bulk-warehouse-storage')->assertSuccessful();

        // 测试回滚
        $this->artisan('ones:bulkWarehouse3:init-transport-bulk-warehouse-storage --rollback=1')->assertSuccessful();
    }
}
