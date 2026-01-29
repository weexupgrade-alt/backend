<?php

namespace Tests\old\Unit\Services\BackendTask;

use App\AdminUser;
use App\Commodity;
use App\CommodityDiscard;
use App\Exceptions\LogicException;
use App\Services\Business\BackendTask\BTaskAdminCommodityDiscardCancel;
use Database\Seeders\AdminUserSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\old\FeatureTestCase;

class BTaskAdminCommodityDiscardCancelTest extends FeatureTestCase
{
    use DatabaseTransactions;

    public function testvalidTargetsQuery()
    {
        $query = CommodityDiscard::query();
        $result = BTaskAdminCommodityDiscardCancel::validTargetsQuery($query);
        $this->assertEquals('', $result);
    }

    public function testDoJobFail()
    {
        $targetId = 0;
        $target = null;
        $btask = new FakeClassCommodityDiscardCancel();
        $this->expectExceptionMessage('未找到订单: ' . $targetId);
        $btask->doJobTest($targetId, $target);
    }
    public function testDoJobSuccess()
    {
        $this->mockUserPanel([]);
        $this->seed(AdminUserSeeder::class);
        $user = AdminUser::find(1);
        $commodity = factory(Commodity::class)->create();
        $discard = factory(CommodityDiscard::class)->create([
            'commodity_id' => $commodity->id,
            'user_id' => 1,
            'warehouse_id' => 1,
            'count' => 1,
            'state' => CommodityDiscard::STATE_CONFIRM
        ]);
        $targetId = $discard->id;
        $target = null;
        $btask = BTaskAdminCommodityDiscardCancel::makeNew([$targetId], $user);
        $this->invokePrivateMethod($btask, 'doJob', [$targetId, &$target]);
        $count = CommodityDiscard::where('id', $targetId)->count();
        $this->assertEquals(0, $count);
    }
    public function testDoJobFailWithLogicException()
    {
        $this->mockUserPanel([]);
        $this->seed(AdminUserSeeder::class);
        $user = AdminUser::find(1);
        $commodity = factory(Commodity::class)->create();
        $discard = factory(CommodityDiscard::class)->create([
            'commodity_id' => $commodity->id,
            'user_id' => 1,
            'warehouse_id' => 1,
            'count' => 1,
            'state' => CommodityDiscard::STATE_FINISHED
        ]);
        $targetId = $discard->id;
        $target = null;
        $btask = BTaskAdminCommodityDiscardCancel::makeNew([$targetId], $user);
        $this->expectException(LogicException::class);
        $this->invokePrivateMethod($btask, 'doJob', [$targetId, &$target]);
    }
}
// @codingStandardsIgnoreStart
class FakeClassCommodityDiscardCancel extends BTaskAdminCommodityDiscardCancel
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
