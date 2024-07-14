<?php

namespace Tests\Commands\Ones\BulkWarehouse3;

use App\BulkCommodity;
use App\BulkStorageBox;
use App\BulkStorageBoxItem;
use App\BulkWarehousesPutStorageBatch;
use App\BulkWarehouseStorage;
use App\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Support\Facades\DB;
use Tests\FeatureTestCase;

class CompleteWarehouse3FieldsToBulkStorageCommandTest extends FeatureTestCase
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
     * 补齐大宗的储位3.0字段 - 成功
     * @test
     * @group feature/commands
     */
    public function testCompleteWarehouse3FieldsSuccess()
    {
        // 构造正在占用的，没有 storage_area,commodity_id 的非转运大宗储位
        for ($i = 0; $i < 10; $i++) {
            $bulkCommodity = factory(BulkCommodity::class)->create([
                'user_id' => $this->user->id
            ]);
            $container = factory(BulkWarehouseStorage::class)->create([
                'warehouse_id' => 1,
                'user_id' => $this->user->id,
                'type' => BulkWarehouseStorage::TYPE_BOX,
                'source' => BulkWarehouseStorage::SOURCE_SCATTERED_PUT_AWAY,
                'storage_area' => null,
                'commodity_id' => null,
                'maxcount' => null,
            ]);
            $box = factory(BulkStorageBox::class)->create([
                'container_id' => $container->id,
                'deleted_at' => null,
                'storage_area' => null,
            ]);
            factory(BulkStorageBoxItem::class)->create([
                'box_id' => $box->id,
                'commodity_id' => $bulkCommodity->id,
                'mounted_count' => 8,
                'storage_batch_id' => factory(BulkWarehousesPutStorageBatch::class)->create([
                    'warehouse_id' => 1
                ])->id,
                'deleted_at' => null,
                'released_at' => null,
                'storage_area' => null,
                'container_id' => null,
                'source' => null,
                'source_id' => null,
                'user_id' => null,
            ]);
        }

        // 执行补全脚本
        $this->artisan('ones:bulkWarehouse3:complete-fields-to-bulk')->assertSuccessful();

        // 补全 maxcount
        $this->artisan('ones:bulkWarehouse3:complete-maxcount-to-bulk')->assertSuccessful();

        // 回滚 maxcount
        $this->artisan('ones:bulkWarehouse3:complete-maxcount-to-bulk --rollback=1')->assertSuccessful();

        // 测试回滚
        $this->artisan('ones:bulkWarehouse3:complete-fields-to-bulk --rollback=1')->assertSuccessful();
    }
}
