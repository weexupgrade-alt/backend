<?php

namespace Tests\Services\BackendTask;

use App\AdminUser;
use App\BulkCommodity;
use App\BulkCommodityDiscard;
use App\Services\BackendTask\BTaskBulkCommodityDiscardCancel;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use App\Exceptions\LogicException;
use App\User;
use Tests\FeatureTestCase;

// 废弃
// class BTaskBulkCommodityDiscardCancelTest extends FeatureTestCase
// {
//     use DatabaseTransactions;

//     public function testvalidTargetsQuery()
//     {
//         $query = BulkCommodityDiscard::query();
//         $result = BTaskBulkCommodityDiscardCancel::validTargetsQuery($query);
//         $this->assertEquals('', $result);
//     }

//     public function testDoJobFail()
//     {
//         $targetId = 0;
//         $target = null;
//         $btask = new FakeClassBulkCommodityClientDiscardCancel();
//         $this->expectExceptionMessage('未找到订单:' . $targetId);
//         $btask->doJobTest($targetId, $target);
//     }
//     public function testDoJobSuccess()
//     {
//         $this->mockUserPanel([]);
//         $bulkCommodity = factory(BulkCommodity::class)->create();
//         $discard = factory(BulkCommodityDiscard::class)->create([
//             'commodity_id' => $bulkCommodity->id,
//             'user_id' => $bulkCommodity->user_id,
//             'warehouse_id' => 1,
//             'count' => 1,
//             'state' => BulkCommodityDiscard::STATE_DRAFT
//         ]);
//         $targetId = $discard->id;
//         $target = null;
//         $btask = BTaskBulkCommodityDiscardCancel::makeNew([$targetId], $bulkCommodity->user);
//         $this->invokePrivateMethod($btask, 'doJob', [$targetId, &$target]);
//         $count = BulkCommodityDiscard::where('id', $targetId)->count();
//         $this->assertEquals(0, $count);
//     }
//     public function testDoJobFailWithLogicException()
//     {
//         $this->mockUserPanel([]);
//         $bulkCommodity = factory(BulkCommodity::class)->create();
//         $discard = factory(BulkCommodityDiscard::class)->create([
//             'commodity_id' => $bulkCommodity->id,
//             'user_id' => $bulkCommodity->user_id,
//             'warehouse_id' => 1,
//             'count' => 1,
//             'state' => BulkCommodityDiscard::STATE_FINISHED
//         ]);
//         $targetId = $discard->id;
//         $target = null;
//         $btask = BTaskBulkCommodityDiscardCancel::makeNew([$targetId], $bulkCommodity->user);
//         $this->expectException(LogicException::class);
//         $this->invokePrivateMethod($btask, 'doJob', [$targetId, &$target]);
//     }
// }
// // @codingStandardsIgnoreStart
// class FakeClassBulkCommodityClientDiscardCancel extends BTaskBulkCommodityDiscardCancel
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
