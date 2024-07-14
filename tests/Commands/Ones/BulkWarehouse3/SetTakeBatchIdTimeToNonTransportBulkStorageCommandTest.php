<?php

namespace Tests\Commands\Ones\BulkWarehouse3;

use App\BulkCommodity;
use App\BulkStorageBox;
use App\BulkStorageBoxItem;
use App\BulkWarehouseStorage;
use App\User;
use Database\Seeders\TestingSeeder;
use DateTime;
use Tests\FeatureTestCase;

class SetTakeBatchIdTimeToNonTransportBulkStorageCommandTest extends FeatureTestCase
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
     * 为大宗非转运储位设置最老批次 - 成功
     * @test
     * @group feature/commands
     */
    public function testSetTakeBatchIdTimeToBulkStorageSuccess()
    {
        // 构造正在占用的 take_batch_id/time 的非转运大宗储位
        $containers = [];
        for ($i = 0; $i < 10; $i++) {
            $bulkCommodity = factory(BulkCommodity::class)->create([
                'user_id' => $this->user->id
            ]);
            $container = factory(BulkWarehouseStorage::class)->create([
                'warehouse_id' => 1,
                'user_id' => $this->user->id,
                'type' => BulkWarehouseStorage::TYPE_BOX,
                'source' => BulkWarehouseStorage::SOURCE_SCATTERED_PUT_AWAY,
                'storage_area' => 'stack',
            ]);
            $box = factory(BulkStorageBox::class)->create([
                'container_id' => $container->id
            ]);

            // 构造两个批次，一个时间早一点
            factory(BulkStorageBoxItem::class)->create([
                'container_id' => $container->container_id,
                'box_id' => $box->id,
                'warehouse_id' => 1,
                'commodity_id' => $bulkCommodity->id,
                'mounted_count' => 8,
                'storage_area' => 'stack',
                'put_on_at' => now()->addDays(-1)
            ]);

            factory(BulkStorageBoxItem::class)->create([
                'container_id' => $container->container_id,
                'box_id' => $box->id,
                'warehouse_id' => 1,
                'commodity_id' => $bulkCommodity->id,
                'mounted_count' => 8,
                'storage_area' => 'stack',
                'put_on_at' => now()
            ]);
            $containers[] = $container;
        }

        // 执行设置脚本
        $this->artisan('ones:bulkWarehouse3:set-takeBatchIdTime-to-non-transport-bulk-storage')->assertSuccessful();

        // 校验最老批次设置是否正确
        foreach ($containers as $container) {
            $container->refresh();
            $date = new DateTime($container->take_batch_time);

            // 查询最老批次
            $batch = $container->storageCommodity()->first();
            $this->assertNotNull($batch);
            $this->assertEquals($batch->id, $container->take_batch_id);
            $this->assertEquals($batch->put_on_at, $container->take_batch_time);

            // 断言最老批次是否是昨天的
            $this->assertEquals(now()->addDays(-1)->format('Y-m-d'), $date->format('Y-m-d'));
        }

        // 执行回滚脚本
        $this->artisan('ones:bulkWarehouse3:set-takeBatchIdTime-to-non-transport-bulk-storage --rollback=1')->assertSuccessful();
    }
}
