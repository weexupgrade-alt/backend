<?php

namespace Tests\Feature\Bulk\Outbound;

use App\BulkCommodity;
use App\BulkStorageBoxItem;
use App\BulkWarehouseStorage;
use App\Models\WarehousesStorageCommoditiesBacklog;
use App\StorageBox;
use App\User;
use App\Warehouse;
use App\WarehouseCommoditiesArea;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\FeatureTestCase;
use Tests\Traits\MockData;
use Tests\Traits\SignIn;

/**
 * @whj-notice 因 大宗储位3.0 现在正在大家独立开发的阶段，各个模块还没有很好衔接
 * 具体到下架方案，其实有一些 "假设" 在里面
 * 这里基于这些 "假设" 做 必要/简单 的测试
 */
class BacklogTest extends FeatureTestCase
{
    use SignIn;
    use WithFaker;
    use MockData;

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
    }

    public function testBulkBackLog()
    {
        $bulkCommodity = factory(BulkCommodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        $container = factory(BulkWarehouseStorage::class)->create([
            'type' => 'box',
            'warehouse_id' => 1,
            'user_id' => null,
            'source' => null,
            'container_id' => $this->faker->randomNumber(),
            'storage_area' => Warehouse::AREA_RACK,
            'commodity_id' => $bulkCommodity->id
        ]);
        $box = factory(StorageBox::class)->create([
            'container_id' => $container->id,
        ]);
        $this->assertEquals($container->storage3Box->id, $box->id);

        $attributes = [
            'box_id' => $box->id,
            'commodity_id' => $bulkCommodity->id,
            'mounted_count' => 1,
            'container_id' => $container->container_id,
            'warehouse_id' => 1,
            'storage_area' => $container->storage_area
        ];
        $batch1 = factory(BulkStorageBoxItem::class)->create(array_merge($attributes, [
            'put_on_at' => '2024-01-01 00:00:00',
        ]));
        $batch2 = factory(BulkStorageBoxItem::class)->create(array_merge($attributes, [
            'put_on_at' => '2024-02-01 00:00:00',
        ]));
        $this->assertEquals($container->storageCommodity->count(), 2);

        // 假设生成一个订单的下架方案
        factory(WarehouseCommoditiesArea::class)->create([
            'commodity_id' => $bulkCommodity->id,
            'warehouse_id' => 1,
            'storage_area' => Warehouse::AREA_RACK,
        ]);
        $container->take_batch_id = $batch1->id;
        $container->take_batch_time = $batch1->put_on_at;
        $container->save();
        WarehousesStorageCommoditiesBacklog::generate(
            $bulkCommodity->id,
            1,
            2,
            123,
            WarehousesStorageCommoditiesBacklog::SOURCE_BULK_NON_TRANSPORT_ORDER,
        );

        // 断言有生成下架方案, 有2个记录：即批次1和批次2 各下架1个
        $backlog = WarehousesStorageCommoditiesBacklog::where([
            'source' => WarehousesStorageCommoditiesBacklog::SOURCE_BULK_NON_TRANSPORT_ORDER,
            'commodity_id' => $bulkCommodity->id,
            'warehouse_id' => 1,
            'source_id' => 123
        ])->get();
        $this->assertEquals(2, $backlog->count());

        // 同时 因为批次都被锁定了， 储位的最老批次 应该为 null 了
        $container->refresh();
        $this->assertNull($container->take_batch_id);
    }
}
