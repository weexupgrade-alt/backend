<?php

namespace Tests\Feature\Admin;

use App\User;
use App\BulkCommodity;
use App\BulkStorageBox;
use Tests\Traits\SignIn;
use App\BulkStorageBoxMap;
use Tests\FeatureTestCase;
use Mockery\MockInterface;
use App\BulkStorageBoxItem;
use App\BulkStorageHistory;
use App\BulkWarehouseStorage;
use App\BulkCommodityWarehouse;
use App\BulkWarehouseEntry;
use App\BulkWarehouseEntryBox;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;

class ReturnPlanEntryStoragesControllerTest extends FeatureTestCase
{
    use DatabaseTransactions;
    use SignIn;

    private $user = null;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
        // mock dispatch service
        $this->mock('dispatch_service', function (MockInterface $mock) {
            $mock->shouldReceive('bulkStorageTouch')->withAnyArgs()->andReturn([]);
        });
        $this->user = User::query()->first();
    }

    /**
     * 库存被锁住，应当无法清空储位
     * @group ReturnPlanEntryStorage
     */
    public function testDeleteStorageWhileLockStorage()
    {
        $bulkCommodity = factory(BulkCommodity::class)->create([
            'user_id' => $this->user->id,
        ]);

        // 构建储位/box/item
        $container = factory(BulkWarehouseStorage::class)->create([
            'type' => 'box',
            'warehouse_id' => 1,
            'user_id' => $this->user->id,
        ]);
        $box = factory(BulkStorageBox::class)->create([
            'container_id' =>  $container->id,
        ]);
        factory(BulkStorageBoxItem::class)->create([
            'box_id' => $box->id,
            'commodity_id' => $bulkCommodity->id,
            'count' => 1,
            'mounted_count' => 1,
        ]);

        // 锁住库存
        $storage = BulkCommodityWarehouse::where([
            'commodity_id' => $bulkCommodity->id,
            'warehouse_id' => 1,
        ])->first();
        $storage->sorting_count = 1;
        $storage->save();

        $response = $this->adminSignIn()->get(
            route('admin.return-plan-entry-tracking.delete', [
                'ids' => $box->id,
            ])
        );
        $response->assertStatus(422)->assertSee('mounted count greater than warehouse total mounted count.');
    }
    /**
     * 退仓入库删除储位成功
     * @group ReturnPlanEntryStorage
     */
    public function testDeleteStorageSuccess()
    {
        $bulkCommodity = factory(BulkCommodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        $container = factory(BulkWarehouseStorage::class)->create([
            'type' => 'box',
            'warehouse_id' => 1,
            'user_id' => $this->user->id,
        ]);
        $box = factory(BulkStorageBox::class)->create([
            'container_id' =>  $container->id,
        ]);
        factory(BulkStorageHistory::class)->create([
            'type' => 'box',
            'container_id' =>  $container->id,
            'user_id' => $this->user->id,
            'released_at' => null
        ]);
        factory(BulkStorageBoxItem::class)->create([
            'box_id' => $box->id,
            'commodity_id' => $bulkCommodity->id,
            'count' => 1,
            'mounted_count' => 1,
        ]);
        $this->adminSignIn()->get(
            route('admin.return-plan-entry-tracking.delete', [
                'ids' => $box->id,
            ])
        )->assertStatus(200);
    }

    /**
     * 查看退仓入库储位成功
     * @group ReturnPlanEntryStorage
     */
    public function testReturnPlanEntryWarehouseStorageSuccess()
    {
        $bulkCommodity = factory(BulkCommodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        $container = factory(BulkWarehouseStorage::class)->create([
            'warehouse_id' => 1,
            'user_id' => $this->user->id,
        ]);
        $box = factory(BulkStorageBox::class)->create([
            'container_id' =>  $container->id,
        ]);
        $warehouseEntry = factory(BulkWarehouseEntry::class)->create([
            'is_transport' => true
        ]);
        $entryBox = factory(BulkWarehouseEntryBox::class)->create([
            'entry_id' => $warehouseEntry->id
        ]);
        factory(BulkStorageBoxMap::class)->create([
            'bulk_warehouse_entry_box_id' => $entryBox->id,
            'bulk_storage_box_id' => $box->id
        ]);
        factory(BulkStorageBoxItem::class)->create([
            'box_id' => $box->id,
            'commodity_id' => $bulkCommodity->id,
            'count' => 1,
            'mounted_count' => 1,
        ]);

        $this->adminSignIn()->get(
            route('admin.return-plan-entry.tracking')
        )->assertSee($warehouseEntry->id);
    }

    /**
     * 退仓入库删除储位失败，扣费锁定
     * @group ReturnPlanEntryStorage
     */
    public function testDeleteStorageBanBySimpleRoughLock()
    {
        // 扣费时的大锁
        $this->artisan("sys:charge:lock-for-schedules-making --lockSeconds=100 --lockType='Bulk'")->assertSuccessful();
        $box = factory(BulkStorageBox::class)->create();
        $this->adminSignIn()->get(
            route('admin.return-plan-entry-tracking.delete', [
                'ids' => $box->id,
            ])
        )->assertStatus(500)->assertSeeText('系统正在对该功能进行锁定中，请稍后再试。');
        // 解锁
        $this->artisan("manuals:charge:delete-lock-for-schedules-making --lockType='Bulk'")->assertSuccessful();
    }
}
