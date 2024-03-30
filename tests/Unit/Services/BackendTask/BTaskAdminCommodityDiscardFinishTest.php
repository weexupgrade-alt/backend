<?php

namespace Tests\Services\BackendTask;

use App\CommodityDiscard;
use App\CommodityWarehouse;
use App\Services\BackendTask\BTaskAdminCommodityDiscardFinish;
use App\WarehouseCommoditiesArea;
use App\WarehousesStorage;
use App\WarehousesStorageCommodity;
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

    /**
     * 模拟库存
     * @param mixed $commodity
     * @param mixed $userId
     * @param mixed $warehouseId
     * @param mixed $storageArea
     * @return void
     * @throws BindingResolutionException
     * @throws InvalidCastException
     */
    public function factoryWarehouseStorage($commodity, $userId, $warehouseId, $storageArea)
    {
        // 构造仓储货物
        $container = factory(WarehousesStorage::class)->create([
            'commodity_id' => $commodity->id,
            'storage_area' => $storageArea,
            'warehouse_id' => $warehouseId,
        ]);

        $batch = factory(WarehousesStorageCommodity::class)->create([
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
