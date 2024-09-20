<?php

namespace Tests\Feature\Admin;

use App\Commodity;
use App\OrderItem;
use App\OutboundOrder;
use App\StorageBox;
use App\Warehouse;
use App\WarehousesStorage;
use App\WarehousesStorageCommodity;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\FeatureTestCase;

class WarehouseCommoditiesControllerTest extends FeatureTestCase
{
    use DatabaseTransactions;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
    }

    /**
     * 测试查看批次信息
     */
    public function testBatch()
    {
        $commodity = factory(Commodity::class)->create();
        $container = factory(WarehousesStorage::class)->create([
            'warehouse_id' => 1,
            'release_at' => null,
            'storage_area' => Warehouse::AREA_RACK,
        ]);
        $storageBox = factory(StorageBox::class)->create([
            'container_id' => $container->id,
            'storage_area' => Warehouse::AREA_RACK,
        ]);
        for ($i = 0; $i < 10; $i++) {
            factory(WarehousesStorageCommodity::class)->create([
                'user_id' => 80000,
                'warehouse_id' => $container->warehouse_id,
                'commodity_id' => $commodity->id,
                'storage_area' => Warehouse::AREA_RACK,
                'container_id' => $container->container_id,
                'mounted_count' => $this->faker->randomDigitNotNull(),
                'box_id' => $storageBox->id,
            ]);
        }

        $resp = $this->adminSignIn()->get(route('admin.warehouse-commodities.batch', ['id' => $commodity->id]))
            ->assertStatus(200)->json('data.data');
        $sortedMountedCounts = $mountedCounts = array_column($resp, 'mounted_count');
        rsort($sortedMountedCounts);
        // 断言返回的数据是根据 mounted_count 逆序排序的
        $this->assertEquals($sortedMountedCounts, $mountedCounts);
    }

    /**
     * 测试获取需求数量
     */
    public function testNeedCount()
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => 80000,
        ]);
        $container = factory(WarehousesStorage::class)->create([
            'warehouse_id' => 1,
            'release_at' => null,
            'storage_area' => Warehouse::AREA_RACK,
            'commodity_id' => $commodity->id,
        ]);
        $container2 = factory(WarehousesStorage::class)->create([
            'warehouse_id' => 1,
            'release_at' => null,
            'storage_area' => Warehouse::AREA_STACK,
            'commodity_id' => $commodity->id,
        ]);
        $storageBox = factory(StorageBox::class)->create([
            'container_id' => $container->id,
            'storage_area' => Warehouse::AREA_RACK,
        ]);
        $storageBox2 = factory(StorageBox::class)->create([
            'container_id' => $container2->id,
            'storage_area' => Warehouse::AREA_STACK,
        ]);
        factory(WarehousesStorageCommodity::class)->create([
            'user_id' => $commodity->user_id,
            'warehouse_id' => $container->warehouse_id,
            'commodity_id' => $commodity->id,
            'storage_area' => Warehouse::AREA_RACK,
            'container_id' => $container->container_id,
            'mounted_count' => $this->faker->randomDigitNotNull(),
            'box_id' => $storageBox->id,
        ]);
        factory(WarehousesStorageCommodity::class)->create([
            'user_id' => $commodity->user_id,
            'warehouse_id' => $container2->warehouse_id,
            'commodity_id' => $commodity->id,
            'storage_area' => Warehouse::AREA_STACK,
            'container_id' => $container2->container_id,
            'mounted_count' => $this->faker->randomDigitNotNull(),
            'box_id' => $storageBox2->id,
        ]);
        $order = factory(OutboundOrder::class)->create([
            'user_id' => $commodity->user_id,
            'warehouse_id' => $container->warehouse_id,
        ]);
        $item = factory(OrderItem::class)->create([
            'orderable_id' => $order->id,
            'orderable_type' => OutboundOrder::class,
            'count' => $this->faker->randomDigitNotNull(),
            'commodity_id' => $commodity->id
        ]);
        $order->state = $this->faker->randomElement([OutboundOrder::STATE_WAITING_FOR_SORT, OutboundOrder::STATE_SORTING, OutboundOrder::STATE_SORTED, OutboundOrder::STATE_UNCHARGED]);
        $order->save();

        $resp = $this->adminSignIn()->get(route('admin.warehouse-commodities.index', ['multiSkuOrBarCode' => $commodity->barCode]))
            ->assertStatus(200)->json('data.data.0');
        // 断言need_count是所有未完成的出库单中的需求数量
        $this->assertEquals($item->count, $resp['need_count']);
    }
}
