<?php

namespace Tests\Services\BackendTask;

use App\AdminUser;
use App\Commodity;
use App\CommodityDiscard;
use App\CommodityWarehouse;
use App\InventoryLog;
use App\Models\WarehouseStorageCommodityBacklog;
use App\Services\BackendTask\BTaskAdminCommodityDiscardFinish;
use App\WarehouseStorageBox;
use App\WarehouseStorageHistory;
use App\Warehouse;
use App\WarehouseCommoditiesArea;
use App\WarehouseStorage;
use App\WarehouseStorageBoxCommodity;
use Database\Seeders\AdminUserSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Mockery\MockInterface;
use Tests\FeatureTestCase;

class BTaskAdminCommodityDiscardFinishTest extends FeatureTestCase
{
    use DatabaseTransactions;

    public function setUp(): void
    {
        parent::setUp();
        // mock message service
        $this->mock('message_server', function (MockInterface $mock) {
            $mock->shouldReceive('createMessage')->withAnyArgs()->andReturn([]);
        });
    }

    public function testvalidTargetsQuery()
    {
        $query = CommodityDiscard::query();
        $result = BTaskAdminCommodityDiscardFinish::validTargetsQuery($query);
        $this->assertEquals('', $result);
    }

    public function testDoJobFail()
    {
        $targetId = 0;
        $target = null;
        $btask = new FakeClassCommodityDiscardFinish();
        $this->expectExceptionMessage('未找到订单:' . $targetId);
        $btask->doJobTest($targetId, $target);
    }

    public function testDoJobSuccess()
    {
        $this->mockUserPanel([]);
        $this->seed(AdminUserSeeder::class);
        $user = AdminUser::find(1);
        $warehouse = factory(Warehouse::class)->create();
        $commodity = factory(Commodity::class)->create();
        [$container, $batch] = $this->factoryWarehouseStorage($commodity, $user->id, $warehouse->id, Warehouse::AREA_RACK);
        $discard = factory(CommodityDiscard::class)->create([
            'commodity_id' => $commodity->id,
            'user_id' => $user->id,
            'warehouse_id' => $warehouse->id,
            'count' => 1,
            'state' => CommodityDiscard::STATE_CONFIRM
        ]);
        // 构建下架方案，需要有下架方案才能完成出库
        factory(WarehouseStorageCommodityBacklog::class)->create([
            'source_id' => $discard->id,
            'source' => WarehouseStorageCommodityBacklog::SOURCE_COMMODITY_DISCARD,
            'commodity_id' => $commodity->id,
            'warehouse_id' => $warehouse->id,
            'count' => 1,
            'container_id' => $container->container_id,
            'batch_id' => $batch->id,
            'warehouses_storages_id' => $container->id,
            'is_location_last_storage' => false,
            'put_on_at' => now(),
            'serial_number' => 1,
        ]);

        $targetId = $discard->id;
        $target = null;
        $btask = BTaskAdminCommodityDiscardFinish::makeNew([$targetId], $user);
        $this->invokePrivateMethod($btask, 'doJob', [$targetId, &$target]);
        $count = CommodityDiscard::where([
            'id' => $targetId,
            'state' => CommodityDiscard::STATE_FINISHED
        ])
            ->count();
        $this->assertEquals(1, $count);
    }

    /**
     * 模拟库存
     * @param mixed $commodity
     * @param mixed $userId
     * @param mixed $warehouseId
     * @param mixed $storageArea
     * @return array
     * @throws BindingResolutionException
     * @throws InvalidCastException
     */
    public function factoryWarehouseStorage($commodity, $userId, $warehouseId, $storageArea)
    {
        // 构造仓储货物
        $container = null;
        if ($storageArea == Warehouse::AREA_RACK) {
            //流通区只有一个储位
            $container = WarehouseStorage::query()->where([
                'commodity_id' => $commodity->id,
                'storage_area' => $storageArea,
                'warehouse_id' => $warehouseId,
            ])->first();
        }
        if (!$container) {
            $container = factory(WarehouseStorage::class)->create([
                'commodity_id' => $commodity->id,
                'storage_area' => $storageArea,
                'warehouse_id' => $warehouseId,
                'container_id' => mt_rand(78000, 88000),
            ]);
            factory(WarehouseStorageBox::class)->create([
                'container_id' => $container->id,
            ]);
            factory(WarehouseStorageHistory::class)->create([
                'user_id' => $commodity->user_id,
                'type' => WarehouseStorage::TYPE_BOX,
                'source' => InventoryLog::CHANGE_METHOD_WARE_HOUSE_ENTRY,
                'container_id' => $container->id,
            ]);
        }
        $batch = factory(WarehouseStorageBoxCommodity::class)->create([
            'count' => 1,
            'mounted_count' => 1,
            'user_id' => $userId,
            'commodity_id' => $commodity->id,
            'container_id' => $container->container_id,
            'warehouse_id' => $warehouseId,
            'released_at' => null,
            'storage_area' => $storageArea,
        ]);
        $container->take_batch_id = $batch->id;
        $container->take_batch_time = $batch->put_on_at;
        $container->save();

        factory(CommodityWarehouse::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => $warehouseId,
            'sorting_count' => 0
        ]);

        factory(WarehouseCommoditiesArea::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => $warehouseId,
            'storage_area' => $storageArea,
        ]);

        return [$container, $batch];
    }
}

// @codingStandardsIgnoreStart
class FakeClassCommodityDiscardFinish extends BTaskAdminCommodityDiscardFinish
{
    public function __construct()
    {
        parent::__construct([]);
    }

    public function doJobTest($targetId, $target)
    {
        return parent::doJob($targetId, $target);
    }
}
// @codingStandardsIgnoreEnd
