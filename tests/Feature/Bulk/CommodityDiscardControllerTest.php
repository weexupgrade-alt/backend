<?php

namespace Tests\Feature\Bulk;

use App\BackendTask;
use App\BulkCommodity;
use App\BulkCommodityDiscard;
use App\BulkCommodityWarehouse;
use App\BulkWarehouseStorage;
use App\Jobs\BackendTaskProcessJob;
use App\Services\BackendTask\BTaskBulkCommodityDiscardCancel;
use App\Services\BackendTask\BTaskBulkCommodityDiscardConfirm;
use App\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\Queue;
use Tests\FeatureTestCase;
use Tests\Traits\SignIn;

class CommodityDiscardControllerTest extends FeatureTestCase
{
    use SignIn;
    use WithFaker;

    private $user = null;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
        $this->user = User::find(80000);
    }

    /**
     * 查询大宗商品弃置列表 - 成功
     * @group bulk-discards
     */
    public function testGetBulkCommodityDiscardsSuccess()
    {
        $bulkCommodity = factory(BulkCommodity::class)->create(
            ['user_id' => $this->user->id]
        );
        $discard = factory(BulkCommodityDiscard::class)->create([
            'commodity_id' => $bulkCommodity->id,
            'user_id' => $bulkCommodity->user_id,
            'warehouse_id' => 1,
            'count' => 1,
            'state' => BulkCommodityDiscard::STATE_DRAFT
        ]);
        $searchList = [
            'multiSkuOrBarCode' => $bulkCommodity->barCode,
            'state' => BulkCommodityDiscard::STATE_DRAFT
        ];
        foreach ($searchList as $key => $val) {
            $this->signIn($this->user)->get(
                route('bulk.commodity-discard.index', [$key => $val])
            )->assertStatus(200)
            ->assertJsonFragment(['id' => $discard->id]);
        }
    }
    /**
     * 取消大宗商品弃置列表 - 成功
     * @group bulk-discards
     */
    public function testDelteBulkCommodityDiscardsSuccess()
    {
        $bulkCommodity = factory(BulkCommodity::class)->create(
            ['user_id' => $this->user->id]
        );
        $discard = factory(BulkCommodityDiscard::class)->create([
            'commodity_id' => $bulkCommodity->id,
            'user_id' => $bulkCommodity->user_id,
            'warehouse_id' => 1,
            'count' => 1,
            'state' => BulkCommodityDiscard::STATE_DRAFT
        ]);

        $this->signIn($this->user)->delete(
            route('bulk.commodity-discard.cancel', ['id' => $discard->id])
        )->assertStatus(200);
        $this->assertEquals(0, BulkCommodityDiscard::count());
    }
    /**
     * 取消大宗商品弃置列表 - 成功
     * @group bulk-discards
     */
    public function testDelteBulkCommodityDiscardsFail()
    {
        $bulkCommodity = factory(BulkCommodity::class)->create(
            ['user_id' => $this->user->id]
        );
        $discard = factory(BulkCommodityDiscard::class)->create([
            'commodity_id' => $bulkCommodity->id,
            'user_id' => $bulkCommodity->user_id,
            'warehouse_id' => 1,
            'count' => 1,
            'state' => BulkCommodityDiscard::STATE_CONFIRM
        ]);

        $this->signIn($this->user)->delete(
            route('bulk.commodity-discard.cancel', ['id' => $discard->id])
        )->assertStatus(400)
        ->assertSeeText('当前状态不能作废');
    }
    /**
     * 大宗商品弃置确认失败 - 库存被锁定
     * @group bulk-discards
     */
    public function testConfirmBulkCommodityDiscardsFail()
    {
        $bulkCommodity = factory(BulkCommodity::class)->create(
            ['user_id' => $this->user->id]
        );
        $discard = factory(BulkCommodityDiscard::class)->create([
            'commodity_id' => $bulkCommodity->id,
            'user_id' => $bulkCommodity->user_id,
            'warehouse_id' => 1,
            'count' => 1,
            'state' => BulkCommodityDiscard::STATE_DRAFT
        ]);
        //构建一个空储位
        factory(BulkWarehouseStorage::class)->create([
            'type' => 'box',
            'warehouse_id' => 1,
            'user_id' => null,
            'source' => null,
        ]);
        BulkWarehouseStorage::scatterPutawayWithNewContainer(
            $bulkCommodity->id,
            1,
            1,
            [
                'commodity_id' => $bulkCommodity->id,
                'warehouse_id' => 1,
                'count' => 1,
                'from' => 'special_admin_scatter_putaway',
            ]
        );
        // 锁住库存
        $storage = BulkCommodityWarehouse::where([
            'commodity_id' => $bulkCommodity->id,
            'warehouse_id' => 1,
        ])->first();
        $storage->sorting_count = 1;
        $storage->save();
        $this->signIn($this->user)->put(
            route('bulk.commodity-discard.confirm', ['id' => $discard->id]),
        )->assertStatus(422)
        ->assertSeeText('\u5546\u54c1\u5e93\u5b58\u4e0d\u8db3(\u53ea\u80fd\u4ece\u975e\u8f6c\u8fd0\u50a8\u4f4d,\u4e14\u672a\u9501\u5b9a\u90e8\u5206\u5f03\u7f6e)');//商品库存不只能从非转运储且未锁定部分弃
    }
    /**
     * 大宗商品弃置批量确认 - 成功
     * @group bulk-discards
     */
    public function testBatchConfirmBulkCommodityDiscardsSuccess()
    {
        $bulkCommodity = factory(BulkCommodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        factory(BulkCommodityDiscard::class, 10)->create([
            'commodity_id' => $bulkCommodity->id,
            'user_id' => $bulkCommodity->user->id,
            'warehouse_id' => 1,
            'count' => 1,
        ]);
        $discards = BulkCommodityDiscard::all()->pluck('id');
        Queue::fake();
        $this->signIn($this->user)->putJson(
            route('bulk.commodity-discard.batch-confirm'),
            [
                'ids' => $discards,
            ]
        )->assertStatus(200)
        ->assertJsonFragment(['totalTargetNum' => 10]);

        Queue::assertPushedOn('backend_task', BackendTaskProcessJob::class);
        $taskCount = BackendTask::where('type', BTaskBulkCommodityDiscardConfirm::TYPE)->count();
        $this->assertEquals(1, $taskCount);
    }
    /**
     * 大宗弃置批量确认参数不正确
     * @group bulk-discards
     */
    public function testDiscardBatchConfirmFail()
    {
        $this->signIn($this->user)->putJson(
            route('bulk.commodity-discard.batch-confirm'),
            [
                'ids' => '1,2,3',
            ]
        )->assertStatus(400)
        ->assertSee('参数格式不正确');
    }
    /**
     * 大宗弃置批量确认参数不正确
     * @group bulk-discards
     */
    public function testDiscardBatchConfirmNullParamFail()
    {
        $this->signIn($this->user)->putJson(
            route('bulk.commodity-discard.batch-confirm'),
        )->assertStatus(400)
        ->assertSee('指定的批量操作参数不正确');
    }
    /**
     * 大宗商品弃置批量取消 - 成功
     * @group bulk-discards
     */
    public function testBatchCancelBulkCommodityDiscardsSuccess()
    {
        $bulkCommodity = factory(BulkCommodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        factory(BulkCommodityDiscard::class, 10)->create([
            'commodity_id' => $bulkCommodity->id,
            'user_id' => $bulkCommodity->user->id,
            'warehouse_id' => 1,
            'count' => 1,
        ]);
        Queue::fake();
        $this->signIn($this->user)->deleteJson(
            route('bulk.commodity-discard.batch-cancel'),
            [
                'state' => BulkCommodityDiscard::STATE_DRAFT,
            ]
        )->assertStatus(200)
        ->assertJsonFragment(['totalTargetNum' => 10]);

        Queue::assertPushedOn('backend_task', BackendTaskProcessJob::class);
        $taskCount = BackendTask::where('type', BTaskBulkCommodityDiscardCancel::TYPE)->count();
        $this->assertEquals(1, $taskCount);
    }
    /**
     * 大宗弃置批量作废 所有页执行失败，数量过大
     * @group bulk-discards
     */
    public function testDiscardBatchCancelWithTotalExceedFail()
    {
        $bulkCommodity = factory(BulkCommodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        $generated = BTaskBulkCommodityDiscardCancel::$maxTargetsNum + 1;
        factory(BulkCommodityDiscard::class, $generated)->create([
            'commodity_id' => $bulkCommodity->id,
            'user_id' => $bulkCommodity->user->id,
            'warehouse_id' => 1,
            'count' => 1,
            'state' => BulkCommodityDiscard::STATE_DRAFT
        ]);
        $this->signIn($this->user)->deleteJson(
            route('bulk.commodity-discard.batch-cancel'),
            [
                'warehouseId' => 1,
                'state' => BulkCommodityDiscard::STATE_DRAFT
            ]
        )->assertStatus(400)
        ->assertSee('数目过大');
    }
    /**
     * 大宗弃置批量作废 所有页执行失败，非草稿状态
     * @group bulk-discards
     */
    public function testDiscardBatchCancelWithNonDraftFail()
    {
        $this->signIn($this->user)->deleteJson(
            route('bulk.commodity-discard.batch-cancel'),
            [
                'warehouseId' => 1,
                'state' => BulkCommodityDiscard::STATE_CONFIRM
            ]
        )->assertStatus(400)
        ->assertSee('只有草稿状态的弃置订单才能执行批量操作');
    }
}
