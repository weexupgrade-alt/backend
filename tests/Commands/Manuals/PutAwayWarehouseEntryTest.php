<?php

namespace Tests\Commands\Manuals;

use App\BulkOutboundOrder;
use App\ChargeDetail;
use App\Commodity;
use App\Console\Commands\Sys\SystemReconcile;
use App\OutboundOrder;
use App\ReconcileLog;
use App\ReturnOrder;
use App\Services\Notify\Feishu;
use App\User;
use App\WarehouseEntry;
use App\WarehouseEntryBox;
use App\WarehouseEntryBoxItem;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Redis;
use Mockery\MockInterface;
use Tests\FeatureTestCase;
use Tests\TestCase;

/**
 * @deprecated 2023-09-22 因为储位 3.0 带来的变化，此脚本已经不适用了，需要大量调整。
 * 先注释掉，如果以后仍有此需求，再进行重写。
 */
class PutAwayWarehouseEntryTest extends FeatureTestCase
{
    use DatabaseTransactions;

    public function setUp(): void
    {
//        parent::setUp();
//        $this->seed(TestingSeeder::class);
//        $user = User::query()->first();
//        $user->balance = 100;
//        $user->credit = 100;
//        $user->save();
//        $this->user = $user;
//        $this->mockUserPanel($user->getAttributes());
//        $this->user = $user;
//
//
//        $this->mock("dispatch_service", function ($mock) {
//            $mock->shouldReceive('getCommodityStorage')->withAnyArgs()->andReturn([
//                [
//                    'id' => 1,
//                    'warehouse_id' => 1,
//                    'container_id' => 1,
//                ],[
//                    'id' => 2,
//                    'warehouse_id' => 1,
//                    'container_id' => 2,
//                ],[
//                    'id' => 3,
//                    'warehouse_id' => 1,
//                    'container_id' => 3,
//                ],
//            ]);
//            $mock->shouldReceive('commodityStorageHold')->withAnyArgs();
//        });
//        // mock message service
//        $this->mock('message_server', function (MockInterface $mock) {
//            $mock->shouldReceive('createMessage')->withAnyArgs()->andReturn([]);
//        });
    }

    /**
     * 测试正常情况
     * @test
     * @return void
     */
    public function testHandle(): void
    {
//        $entry = factory(WarehouseEntry::class)->create([
//            'warehouse_id' => 1,
//            'user_id' => $this->user->id,
//        ]);
//        $entry->refresh();
//        $box = factory(WarehouseEntryBox::class)->create([
//            'entry_id' => $entry->id,
//        ]);
//        // 构建三个商品
//        $commodity1 = factory(Commodity::class)->create([
//            'user_id' => $this->user->id,
//        ]);
//        $commodity2 = factory(Commodity::class)->create([
//            'user_id' => $this->user->id,
//        ]);
//        $commodity3 = factory(Commodity::class)->create([
//            'user_id' => $this->user->id,
//        ]);
//
//        $box->refresh();
//        $commodity1->refresh();
//        $commodity2->refresh();
//        $commodity3->refresh();
//
//        factory(WarehouseEntryBoxItem::class)->create([
//            'box_id' => $box->id,
//            'commodity_id' => $commodity1->id,
//            'count' => 3
//        ]);
//        factory(WarehouseEntryBoxItem::class)->create([
//            'box_id' => $box->id,
//            'commodity_id' => $commodity2->id,
//            'count' => 3
//        ]);
//        factory(WarehouseEntryBoxItem::class)->create([
//            'box_id' => $box->id,
//            'commodity_id' => $commodity3->id,
//            'count' => 3
//        ]);
//
//        // 先给这个头程上架部分商品
//        $entry->runCharge([[[
//            'id' => $commodity1->id,
//            'count' => 5, //多上架2个
//            'boxid' => $box->id,
//            'unqualified_count' => 0,
//        ], [
//            'id' => $commodity2->id,
//            'count' => 1, // 少上架2个
//            'boxid' => $box->id,
//            'unqualified_count' => 0,
//        ]], null, false]);
//
//        // 通过 PutAwayWarehouseEntry 来上架或者下架其他部分
//        $this->artisan("manual:full-putaway-warehouse-entry --entryId={$entry->entryId}")
//            ->assertExitCode(0);
//        Redis::del('full-putaway-warehouse-entry');
//
//        // 检查上架结果，库存应当都是3
//        $this->assertEquals(3, $commodity1->totalCountByWarehouse(1));
//        $this->assertEquals(3, $commodity2->totalCountByWarehouse(1));
//        $this->assertEquals(3, $commodity3->totalCountByWarehouse(1));
    }
}
