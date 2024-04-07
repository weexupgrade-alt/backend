<?php

namespace Tests\Unit\Services\Inventory\Manger;

use App\AdminUser;
use App\Commodity;
use App\CommodityWarehouse;
use App\Warehouse;
use App\WarehouseEntry;
use Tests\FeatureTestCase;
use App\WarehousesStorage;
use App\WarehouseEntryBox;
use App\WarehouseEntryBoxItem;
use App\WarehousesStorageCommodity;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use App\Services\Inventory\StorageManager\ShelvesManager;
use Mockery\MockInterface;

class ShelvesManagerTest extends FeatureTestCase
{
    use WithFaker;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
        $this->mock(AuthFactory::class, function (MockInterface $mock) {
            $mock->shouldReceive('guard')->withAnyArgs()->andReturn($mock);
            $mock->shouldReceive('user')->withAnyArgs()->andReturn(AdminUser::find(1));
        });
    }
    /**
     * 测试首次上架获取可用储位数量
     * @group Inventory
     */
    public function testGetAvailableWarehouseStorageCountWithFirstOnShelve()
    {
        $userId = 80000;
        $commodity = factory(Commodity::class)->create([
            'user_id' => $userId
        ]);
        $warehouseEntry = factory(WarehouseEntry::class)->create([
            'item_count' => 1,
        ]);
        $warehouseEntry->state = WarehouseEntry::STATE_ON_SHELVES;
        $warehouseEntry->save();
        $warehouseEntryBox = factory(WarehouseEntryBox::class)->create([
            'entry_id' => $warehouseEntry->id,
        ]);
        factory(WarehouseEntryBoxItem::class)->create([
            'commodity_id' => $commodity->id,
            'box_id' => $warehouseEntryBox->id,
        ]);
        $shelveManager = new ShelvesManager(
            $commodity->id,
            $warehouseEntry->warehouse_id,
            $warehouseEntry->total_items_count,
            ShelvesManager::SOURCE_TYPE_WAREHOUSE_ENTRIES,
            $warehouseEntry->id
        );
        $this->assertEmpty($shelveManager->getAvailableWarehouseStorage());
    }
    /**
     * 测试有流通区储位时上架获取可用储位数量
     * @group Inventory
     */
    public function testGetAvailableWarehouseStorageCountWithRackWarehouseStorage()
    {
        $userId = 80000;
        $commodity = factory(Commodity::class)->create([
            'user_id' => $userId
        ]);
        $warehouseEntry = factory(WarehouseEntry::class)->create([
            'item_count' => 1,
        ]);
        factory(CommodityWarehouse::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => $warehouseEntry->warehouse_id
        ]);
        $warehouseEntry->state = WarehouseEntry::STATE_ON_SHELVES;
        $warehouseEntry->save();
        $warehouseEntryBox = factory(WarehouseEntryBox::class)->create([
            'entry_id' => $warehouseEntry->id,
        ]);
        factory(WarehouseEntryBoxItem::class)->create([
            'commodity_id' => $commodity->id,
            'box_id' => $warehouseEntryBox->id,
        ]);
        $storage = factory(WarehousesStorage::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => $warehouseEntry->warehouse_id,
            'storage_area' => Warehouse::AREA_RACK,
            'maxcount' => 100,
        ]);
        $wsCommodity = factory(WarehousesStorageCommodity::class)->create([
            'count' => $this->faker->numberBetween(1, 100),
            'mounted_count' => $this->faker->numberBetween(1, 100),
            'user_id' => $userId,
            'commodity_id' => $commodity->id,
            'container_id' => $storage->container_id,
            'warehouse_id' => $warehouseEntry->warehouse_id,
            'released_at' => null,
            'storage_area' => Warehouse::AREA_RACK,
        ]);
        $shelveManager = new ShelvesManager(
            $commodity->id,
            $warehouseEntry->warehouse_id,
            $warehouseEntry->total_items_count,
            ShelvesManager::SOURCE_TYPE_WAREHOUSE_ENTRIES,
            $warehouseEntry->id
        );
        $this->assertEquals(
            ($storage->maxcount - $wsCommodity->mounted_count),
            $shelveManager->getAvailableWarehouseStorage()['can_count']
        );
    }
    /**
     * 测试有流通区和密集区储位时上架获取可用储位数量
     * @group Inventory
     */
    public function testGetAvailableWarehouseStorageCountWithMultiWarehouseStorage()
    {
        $userId = 80000;
        $commodity = factory(Commodity::class)->create([
            'user_id' => $userId
        ]);
        $warehouseEntry = factory(WarehouseEntry::class)->create([
            'item_count' => 1,
        ]);
        factory(CommodityWarehouse::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => $warehouseEntry->warehouse_id
        ]);
        $warehouseEntry->state = WarehouseEntry::STATE_ON_SHELVES;
        $warehouseEntry->save();
        $warehouseEntryBox = factory(WarehouseEntryBox::class)->create([
            'entry_id' => $warehouseEntry->id,
        ]);
        factory(WarehouseEntryBoxItem::class)->create([
            'commodity_id' => $commodity->id,
            'box_id' => $warehouseEntryBox->id,
        ]);
        $availableCount = 0;
        for ($i = 0; $i < 3; $i++) {
            $area = $i == 0 ? Warehouse::AREA_RACK : Warehouse::AREA_STACK;
            $storage = factory(WarehousesStorage::class)->create([
                'commodity_id' => $commodity->id,
                'warehouse_id' => $warehouseEntry->warehouse_id,
                'storage_area' => $area,
                'maxcount' => 100,
            ]);
            $wsCommodity = factory(WarehousesStorageCommodity::class)->create([
                'count' => $i == 0 ? 1 : $this->faker->numberBetween(10, 100),
                'mounted_count' => $i == 0 ? 1 : $this->faker->numberBetween(10, 100),
                'user_id' => $userId,
                'commodity_id' => $commodity->id,
                'container_id' => $storage->container_id,
                'warehouse_id' => $warehouseEntry->warehouse_id,
                'released_at' => null,
                'storage_area' => $area,
            ]);
            if ($i > 0) {
                // 此处生成的流通区可用储位比密集区多,但优先采用密集区储位
                $availableCount = max($availableCount, ($storage->maxcount - $wsCommodity->mounted_count));
            }
        }
        $shelveManager = new ShelvesManager(
            $commodity->id,
            $warehouseEntry->warehouse_id,
            $warehouseEntry->total_items_count,
            ShelvesManager::SOURCE_TYPE_WAREHOUSE_ENTRIES,
            $warehouseEntry->id
        );
        $this->assertEquals($availableCount, $shelveManager->getAvailableWarehouseStorage()['can_count']);
    }
}
