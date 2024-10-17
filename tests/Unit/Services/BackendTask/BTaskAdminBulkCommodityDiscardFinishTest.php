<?php

namespace Tests\Services\BackendTask;

use App\BackendTask;
use Tests\TestCase;
use App\AdminUser;
use App\BulkCommodity;
use App\BulkCommodityDiscard;
use App\Exceptions\InventoryException;
use App\Services\BackendTask\BTaskAdminBulkCommodityDiscardFinish;
use Database\Seeders\AdminUserSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\FeatureTestCase;

// 废弃
// class BTaskAdminBulkCommodityDiscardFinishTest extends FeatureTestCase
// {
//     use DatabaseTransactions;

//     public function testvalidTargetsQuery()
//     {
//         $query = BulkCommodityDiscard::query();
//         $result = BTaskAdminBulkCommodityDiscardFinish::validTargetsQuery($query);
//         $this->assertEquals('', $result);
//     }

//     public function testDoJobFail()
//     {
//         $targetId = 0;
//         $target = null;
//         $btask = new FakeClassBulkCommodityDiscardFinish();
//         $this->expectExceptionMessage('未找到订单:' . $targetId);
//         $btask->doJobTest($targetId, $target);
//     }
//     public function testDoJobFailWithInventoryException()
//     {
//         $this->mockUserPanel([]);
//         $this->seed(AdminUserSeeder::class);
//         $user = AdminUser::find(1);
//         $bulkCommodity = factory(BulkCommodity::class)->create();
//         $discard = factory(BulkCommodityDiscard::class)->create([
//             'commodity_id' => $bulkCommodity->id,
//             'user_id' => 1,
//             'warehouse_id' => 1,
//             'count' => 1,
//             'state' => BulkCommodityDiscard::STATE_CONFIRM
//         ]);
//         $targetId = $discard->id;
//         $target = null;
//         $btask = BTaskAdminBulkCommodityDiscardFinish::makeNew([$targetId], $user);
//         $this->expectException(InventoryException::class);
//         $this->invokePrivateMethod($btask, 'doJob', [$targetId, &$target]);
//     }
// }
// // @codingStandardsIgnoreStart
// class FakeClassBulkCommodityDiscardFinish extends BTaskAdminBulkCommodityDiscardFinish
// {
//     public function __construct()
//     {
//         parent::__construct([]);
//     }
//     public function doJobTest($targetId, $target)
//     {
//         return parent::doJob($targetId, $target);
//     }
// }
// @codingStandardsIgnoreEnd
