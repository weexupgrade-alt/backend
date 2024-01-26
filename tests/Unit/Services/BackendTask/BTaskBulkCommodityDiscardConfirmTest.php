<?php

namespace Tests\Services\BackendTask;

use App\BulkCommodity;
use App\BulkCommodityDiscard;
use App\BulkCommodityWarehouse;
use App\BulkWarehouseStorage;
use App\Services\BackendTask\BTaskBulkCommodityDiscardConfirm;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use App\Exceptions\LogicException;
use App\Warehouse;
use Tests\FeatureTestCase;

class BTaskBulkCommodityDiscardConfirmTest extends FeatureTestCase
{
    use DatabaseTransactions;

    public function testvalidTargetsQuery()
    {
        $query = BulkCommodityDiscard::query();
        $result = BTaskBulkCommodityDiscardConfirm::validTargetsQuery($query);
        $this->assertEquals('', $result);
    }

    public function testDoJobFail()
    {
        $targetId = 0;
        $target = null;
        $btask = new FakeClassBulkCommodityDiscardConfirm();
        $this->expectExceptionMessage('未找到订单:' . $targetId);
        $btask->doJobTest($targetId, $target);
    }
    public function testDoJobSuccess()
    {
        $this->mockUserPanel([]);
        $warehouse = factory(Warehouse::class)->create();
        $bulkCommodity = factory(BulkCommodity::class)->create();
        $discard = factory(BulkCommodityDiscard::class)->create([
            'commodity_id' => $bulkCommodity->id,
            'user_id' => $bulkCommodity->user_id,
            'warehouse_id' => $warehouse->id,
            'count' => 1,
            'state' => BulkCommodityDiscard::STATE_DRAFT
        ]);
        //构建一个空储位
        factory(BulkWarehouseStorage::class)->create([
            'type' => 'box',
            'warehouse_id' => $warehouse->id,
            'user_id' => null,
            'source' => null,
        ]);

        BulkWarehouseStorage::scatterPutawayWithNewContainer(
            $bulkCommodity->id,
            $warehouse->id,
            1,
            [
                'commodity_id' => $bulkCommodity->id,
                'warehouse_id' => $warehouse->id,
                'count' => 1,
                'from' => 'special_admin_scatter_putaway',
            ]
        );
        $targetId = $discard->id;
        $target = null;
        $btask = BTaskBulkCommodityDiscardConfirm::makeNew([$targetId], $bulkCommodity->user);
        $this->invokePrivateMethod($btask, 'doJob', [$targetId, &$target]);
        $this->assertEquals(BulkCommodityDiscard::STATE_CONFIRM, $discard->refresh()->state);
    }
    public function testDoJobFailWithLogicException()
    {
        $this->mockUserPanel([]);
        $warehouse = factory(Warehouse::class)->create();
        $bulkCommodity = factory(BulkCommodity::class)->create();
        $discard = factory(BulkCommodityDiscard::class)->create([
            'commodity_id' => $bulkCommodity->id,
            'user_id' => $bulkCommodity->user_id,
            'warehouse_id' => $warehouse->id,
            'count' => 1,
            'state' => BulkCommodityDiscard::STATE_DRAFT
        ]);
        //构建一个空储位
        factory(BulkWarehouseStorage::class)->create([
            'type' => 'box',
            'warehouse_id' => $warehouse->id,
            'user_id' => null,
            'source' => null,
        ]);

        BulkWarehouseStorage::scatterPutawayWithNewContainer(
            $bulkCommodity->id,
            $warehouse->id,
            1,
            [
                'commodity_id' => $bulkCommodity->id,
                'warehouse_id' => $warehouse->id,
                'count' => 1,
                'from' => 'special_admin_scatter_putaway',
            ]
        );

        // 锁住库存
        $storage = BulkCommodityWarehouse::where([
            'commodity_id' => $bulkCommodity->id,
            'warehouse_id' => $warehouse->id,
        ])->first();
        $storage->sorting_count = 1;
        $storage->save();
        $targetId = $discard->id;
        $target = null;
        $btask = BTaskBulkCommodityDiscardConfirm::makeNew([$targetId], $bulkCommodity->user);
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('商品库存不足(只能从非转运储位,且未锁定部分弃置)');
        $this->invokePrivateMethod($btask, 'doJob', [$targetId, &$target]);
    }
    public function testDoJobFailWithWrongState()
    {
        $this->mockUserPanel([]);
        $warehouse = factory(Warehouse::class)->create();
        $bulkCommodity = factory(BulkCommodity::class)->create();
        $discard = factory(BulkCommodityDiscard::class)->create([
            'commodity_id' => $bulkCommodity->id,
            'user_id' => $bulkCommodity->user_id,
            'warehouse_id' => $warehouse->id,
            'count' => 1,
            'state' => BulkCommodityDiscard::STATE_FINISHED
        ]);
        $targetId = $discard->id;
        $target = null;
        $btask = BTaskBulkCommodityDiscardConfirm::makeNew([$targetId], $bulkCommodity->user);
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('弃置订单ID：' . $targetId . '，当前状态不能确认');
        $this->invokePrivateMethod($btask, 'doJob', [$targetId, &$target]);
    }
}
// @codingStandardsIgnoreStart
class FakeClassBulkCommodityDiscardConfirm extends BTaskBulkCommodityDiscardConfirm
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
