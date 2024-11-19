<?php

namespace Tests\Services\BackendTask;

use App\Commodity;
use App\CommodityDiscard;
use App\CommodityWarehouse;
use App\Services\BackendTask\BTaskCommodityDiscardConfirm;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use App\Exceptions\LogicException;
use App\Warehouse;
use App\WarehouseCommoditiesArea;
use App\WarehouseStorage;
use App\WarehouseStorageBoxCommodity;
use Tests\FeatureTestCase;

class BTaskCommodityDiscardConfirmTest extends FeatureTestCase
{
    use DatabaseTransactions;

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
        $container = factory(WarehouseStorage::class)->create([
            'commodity_id' => $commodity->id,
            'storage_area' => $storageArea,
            'warehouse_id' => $warehouseId,
        ]);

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
    }

    public function testvalidTargetsQuery()
    {
        $query = CommodityDiscard::query();
        $result = BTaskCommodityDiscardConfirm::validTargetsQuery($query);
        $this->assertEquals('', $result);
    }

    public function testDoJobFail()
    {
        $targetId = 0;
        $target = null;
        $btask = new FakeClassCommodityDiscardConfirm();
        $this->expectExceptionMessage('未找到订单:' . $targetId);
        $btask->doJobTest($targetId, $target);
    }

    public function testDoJobSuccess()
    {
        $this->mockUserPanel([]);
        $warehouse = factory(Warehouse::class)->create();
        $commodity = factory(Commodity::class)->create();
        $discard = factory(CommodityDiscard::class)->create([
            'commodity_id' => $commodity->id,
            'user_id' => $commodity->user_id,
            'warehouse_id' => $warehouse->id,
            'count' => 1,
            'state' => CommodityDiscard::STATE_DRAFT
        ]);

        $this->factoryWarehouseStorage($commodity, $commodity->user_id, $warehouse->id, Warehouse::AREA_RACK);
        $targetId = $discard->id;
        $target = null;
        $btask = BTaskCommodityDiscardConfirm::makeNew([$targetId], $commodity->user);
        $this->invokePrivateMethod($btask, 'doJob', [$targetId, &$target]);
        $this->assertEquals(CommodityDiscard::STATE_CONFIRM, $discard->refresh()->state);
    }

    public function testDoJobFailWithLogicException()
    {
        $this->mockUserPanel([]);
        $warehouse = factory(Warehouse::class)->create();
        $commodity = factory(Commodity::class)->create();
        $discard = factory(CommodityDiscard::class)->create([
            'commodity_id' => $commodity->id,
            'user_id' => $commodity->user_id,
            'warehouse_id' => $warehouse->id,
            'count' => 1,
            'state' => CommodityDiscard::STATE_DRAFT
        ]);

        $targetId = $discard->id;
        $target = null;
        $btask = BTaskCommodityDiscardConfirm::makeNew([$targetId], $commodity->user);
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage("商品：{$commodity->barCode} 可用库存不足（0）");
        $this->invokePrivateMethod($btask, 'doJob', [$targetId, &$target]);
    }

    public function testDoJobFailWithWrongState()
    {
        $this->mockUserPanel([]);
        $warehouse = factory(Warehouse::class)->create();
        $commodity = factory(Commodity::class)->create();
        $discard = factory(CommodityDiscard::class)->create([
            'commodity_id' => $commodity->id,
            'user_id' => $commodity->user_id,
            'warehouse_id' => $warehouse->id,
            'count' => 1,
            'state' => CommodityDiscard::STATE_FINISHED
        ]);
        $targetId = $discard->id;
        $target = null;
        $btask = BTaskCommodityDiscardConfirm::makeNew([$targetId], $commodity->user);
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('弃置订单ID：' . $targetId . '，当前状态不能确认');
        $this->invokePrivateMethod($btask, 'doJob', [$targetId, &$target]);
    }
}

// @codingStandardsIgnoreStart
class FakeClassCommodityDiscardConfirm extends BTaskCommodityDiscardConfirm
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
