<?php

namespace Tests\Services\BackendTask;

use App\AdminUser;
use App\BulkCommodity;
use App\BulkCommodityDiscard;
use App\Services\BackendTask\BTaskAdminBulkCommodityDiscardCancel;
use Database\Seeders\AdminUserSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use App\Exceptions\LogicException;
use Tests\FeatureTestCase;

// 废弃
// class BTaskAdminBulkCommodityDiscardCancelTest extends FeatureTestCase
// {
//     use DatabaseTransactions;

//     public function testvalidTargetsQuery()
//     {
//         $query = BulkCommodityDiscard::query();
//         $result = BTaskAdminBulkCommodityDiscardCancel::validTargetsQuery($query);
//         $this->assertEquals('', $result);
//     }

//     public function testDoJobFail()
//     {
//         $targetId = 0;
//         $target = null;
//         $btask = new FakeClassBulkCommodityDiscardCancel();
//         $this->expectExceptionMessage('未找到订单:' . $targetId);
//         $btask->doJobTest($targetId, $target);
//     }
//     public function testDoJobSuccess()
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
//         $btask = BTaskAdminBulkCommodityDiscardCancel::makeNew([$targetId], $user);
//         $this->invokePrivateMethod($btask, 'doJob', [$targetId, &$target]);
//         $count = BulkCommodityDiscard::where('id', $targetId)->count();
//         $this->assertEquals(0, $count);
//     }
//     public function testDoJobFailWithLogicException()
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
//             'state' => BulkCommodityDiscard::STATE_FINISHED
//         ]);
//         $targetId = $discard->id;
//         $target = null;
//         $btask = BTaskAdminBulkCommodityDiscardCancel::makeNew([$targetId], $user);
//         $this->expectException(LogicException::class);
//         $this->invokePrivateMethod($btask, 'doJob', [$targetId, &$target]);
//     }
// }
// // @codingStandardsIgnoreStart
// class FakeClassBulkCommodityDiscardCancel extends BTaskAdminBulkCommodityDiscardCancel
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
