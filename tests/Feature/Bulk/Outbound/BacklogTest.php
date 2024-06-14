<?php

namespace Tests\Feature\Bulk\Outbound;

use App\BulkCommodity;
use App\BulkStorageBoxItem;
use App\BulkWarehouseStorage;
use App\Models\WarehousesStorageCommoditiesBacklog;
use App\Models\WarehouseStorageTask;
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

    /**
     * @param mixed $bulkCommodity
     * @return array
     */
    public function prepareContainer(mixed $bulkCommodity, $area, $putOnAt1, $putOnAt2): array
    {
        $container = factory(BulkWarehouseStorage::class)->create([
            'type' => 'box',
            'warehouse_id' => 1,
            'user_id' => null,
            'source' => null,
            'container_id' => $this->faker->randomNumber(),
            'storage_area' => $area,
            'commodity_id' => $bulkCommodity->id,
            'data_type' => 'bulk_commodity'
        ]);
        $box = factory(StorageBox::class)->create([
            'container_id' => $container->id,
            'data_type' => 'bulk_commodity'
        ]);
        $box->data_type = 'bulk_commodity';
        $box->save();

        $attributes = [
            'box_id' => $box->id,
            'commodity_id' => $bulkCommodity->id,
            'mounted_count' => 1,
            'container_id' => $container->container_id,
            'warehouse_id' => 1,
            'storage_area' => $container->storage_area
        ];
        $batch1 = factory(BulkStorageBoxItem::class)->create(array_merge($attributes, [
            'put_on_at' => $putOnAt1,
            'box_id' => $box->id,
        ]));
        $batch2 = factory(BulkStorageBoxItem::class)->create(array_merge($attributes, [
            'put_on_at' => $putOnAt2,
            'box_id' => $box->id,
        ]));
        $this->assertEquals($container->storageCommodity->count(), 2);

        $container->take_batch_id = $batch1->id;
        $container->take_batch_time = $batch1->put_on_at;
        $container->save();
        return array($container, $batch1, $batch2);
    }

    public function testOutboundBackLog()
    {
        $bulkCommodity = factory(BulkCommodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        list($container, $batch1, $batch2) = $this->prepareContainer($bulkCommodity, Warehouse::AREA_RACK, '2021-01-01', '2021-01-02');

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
        $backlogs = WarehousesStorageCommoditiesBacklog::where([
            'source' => WarehousesStorageCommoditiesBacklog::SOURCE_BULK_NON_TRANSPORT_ORDER,
            'commodity_id' => $bulkCommodity->id,
            'warehouse_id' => 1,
            'source_id' => 123
        ])->orderBy('batch_id')->get();
        $this->assertEquals(2, $backlogs->count());

        // 同时 因为批次都被锁定了， 储位的最老批次 应该为 null 了
        $container->refresh();
        $this->assertNull($container->take_batch_id);

        // 测试下 backlogs 的 finish 方法, 那么对应批次的库存，应该会被扣减了
        $backlogs->first()->finish();
        $this->assertEquals($backlogs->first()->batch->mounted_count, 0);

        // 测试 backlog 的 cancel 方法，那么储位的最老批次应该会被更新为批次2
        $backlogs->last()->cancel();
        $this->assertEquals($container->refresh()->take_batch_id, $batch2->id);
    }


    /**
     * 测试从特定的 储位生成下架方案
     */
    public function testBacklogBySpecifyContainer()
    {
        $bulkCommodity = factory(BulkCommodity::class)->create(['user_id' => $this->user->id]);
        list($container1, $batch1, $batch2) = $this->prepareContainer($bulkCommodity, Warehouse::AREA_RACK, '2022-01-01', '2022-02-02');
        list($container2, ,) = $this->prepareContainer($bulkCommodity, Warehouse::AREA_RACK, '2023-01-01', '2023-02-02');

        // 指定从 container2 下架, 那么虽然 $container 拥有更早的批次，但还是会从 $container2 下架
        WarehousesStorageCommoditiesBacklog::generate(
            $bulkCommodity->id,
            1,
            2,
            123,
            WarehousesStorageCommoditiesBacklog::SOURCE_BULK_COMMODITY_DISCARD,
            [$container2->id]
        );

        // 断言有生成下架方案, 有2个记录：即批次1和批次2 各下架1个
        $backlogs = WarehousesStorageCommoditiesBacklog::where([
            'source' => WarehousesStorageCommoditiesBacklog::SOURCE_BULK_COMMODITY_DISCARD,
            'commodity_id' => $bulkCommodity->id,
            'warehouse_id' => 1,
            'source_id' => 123
        ])->get();
        $this->assertEquals(2, $backlogs->count());
        $this->assertEquals($container2->id, $backlogs->first()->warehouses_storages_id);
    }

    /**
     * 测试补货，应该从密集区下架
     */
    public function testBulkTransfer()
    {
        $bulkCommodity = factory(BulkCommodity::class)->create(['user_id' => $this->user->id]);
        list($container1, $batch1, $batch2) = $this->prepareContainer($bulkCommodity, Warehouse::AREA_RACK, '2022-01-01', '2022-02-02');
        list($containerStack, ,) = $this->prepareContainer($bulkCommodity, Warehouse::AREA_STACK, '2023-01-01', '2023-02-02');
        $source = $this->faker->randomElement([  // 只要是这些任务当中的1个，都应该从密集区下架
            WarehouseStorageTask::SOURCE_BULK_RACK_COMMODITIES_TRANSFER,
            WarehouseStorageTask::SOURCE_BULK_OUTBOUND_RACK_COMMODITIES_TRANSFER,
            WarehouseStorageTask::SOURCE_BULK_ROBOT_RACK_COMMODITIES_TRANSFER,
            WarehouseStorageTask::SOURCE_BULK_ROBOT_OUTBOUND_RACK_COMMODITIES_TRANSFER,
        ]);
        WarehousesStorageCommoditiesBacklog::generate(
            $bulkCommodity->id,
            1,
            2,
            123,
            $source,
            [$containerStack->id]
        );
        // 断言有生成下架方案, 有2个记录：即批次1和批次2 各下架1个
        $backlogs = WarehousesStorageCommoditiesBacklog::where([
            'source' => $source,
            'commodity_id' => $bulkCommodity->id,
            'warehouse_id' => 1,
            'source_id' => 123
        ])->get();
        $this->assertEquals(2, $backlogs->count());
        $this->assertEquals($containerStack->id, $backlogs->first()->warehouses_storages_id);
    }


    /**
     * @return void
     * 测试优先从密集区下架
     */
    public function testStackFirst()
    {
        $bulkCommodity = factory(BulkCommodity::class)->create(['user_id' => $this->user->id]);
        list($containerRack, $batch1, $batch2) = $this->prepareContainer($bulkCommodity, Warehouse::AREA_RACK, '2022-01-01', '2022-02-02');
        list($containerStack, ,) = $this->prepareContainer($bulkCommodity, Warehouse::AREA_STACK, '2023-01-01', '2023-02-02');

        // 这些来源，优先从密集区下架
        $source = $this->faker->randomElement([
            WarehouseStorageTask::SOURCE_BULK_SCATTERED_PUT_AWAY,
            WarehouseStorageTask::SOURCE_BULK_COMMODITY_CHANGE_TYPE,
            WarehouseStorageTask::SOURCE_RETURN_PLAN_COMMODITY_CHANGE_TYPE,
            WarehousesStorageCommoditiesBacklog::SOURCE_BULK_COMMODITY_DISCARD,
        ]);

        // 那么此时如果下架3个，会有3条记录，其中1、2 是从密集区储位下架的，3是从流通区储位下架的
        WarehousesStorageCommoditiesBacklog::generate(
            $bulkCommodity->id,
            1,
            3,
            123,
            $source
        );

        // 断言有生成下架方案, 有2个记录：即批次1和批次2 各下架1个
        $backlogs = WarehousesStorageCommoditiesBacklog::where([
            'source' => $source,
            'commodity_id' => $bulkCommodity->id,
            'warehouse_id' => 1,
            'source_id' => 123
        ])->orderBy('id')->get();
        $this->assertEquals(3, $backlogs->count());
        $this->assertEquals($containerStack->id, $backlogs[0]->warehouses_storages_id);
        $this->assertEquals($containerStack->id, $backlogs[1]->warehouses_storages_id);
        $this->assertEquals($containerRack->id, $backlogs[2]->warehouses_storages_id);
    }
}
