<?php

namespace Tests\Feature\Admin;

use App\AdminRole;
use App\AdminUser;
use App\BulkCommodity;
use App\BulkCommodityDiscard;
use App\BulkCommodityWarehouse;
use App\BulkStorageBox;
use App\BulkStorageBoxItem;
use App\BulkStorageHistory;
use App\BulkWarehouseStorage;
use App\User;
use Carbon\Carbon;
use Database\Seeders\AdminUserSeeder;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\FeatureTestCase;
use Tests\TestCase;
use Tests\Traits\SignIn;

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
        $this->mock("dispatch_service", function ($mock) {
            $mock->shouldReceive('bulkStorageTouch')->withAnyArgs();
        });
        $this->user = User::query()->first();
    }

    /**
     * 构建数据
     * @param $type string 储位类型
     */
    public function factoryData($type): array
    {
        $bulkCommodity = factory(BulkCommodity::class)->create([
            'user_id' => $this->user->id,
        ]);

        // 构建储位/box/item
        $container = factory(BulkWarehouseStorage::class)->create([
            'type' => $type,
            'warehouse_id' => 1,
            'user_id' => $this->user->id,
        ]);
        //构建 储位历史
        factory(BulkStorageHistory::class)->create([
            'container_id' => $container->id,
            'type' => $type,
            'next_paid_at' => Carbon::now(),
            'user_id' => $this->user->id,
            'released_at' => null
        ]);
        $box = factory(BulkStorageBox::class)->create([
            'container_id' => $container->id,
        ]);
        factory(BulkStorageBoxItem::class)->create([
            'box_id' => $box->id,
            'commodity_id' => $bulkCommodity->id,
            'count' => 1,
            'mounted_count' => 1,
        ]);
        return array($bulkCommodity, $box);
    }

    /**
     * 库存被锁住，应当无法清空储位
     */
    public function testDeleteStorageWhileLockStorage()
    {
        list($bulkCommodity, $box) = $this->factoryData('box');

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
     * 测试删除转运储位
     * 转运储位没有锁定库存，应当可以正常删除
     */
    public function testDeleteStorageWithTransport()
    {
        $this->withoutExceptionHandling();
        list($bulkCommodity, $box) = $this->factoryData('transport_box');

        $this->adminSignIn()->get(
            route('admin.return-plan-entry-tracking.delete', [
                'ids' => $box->id,
            ])
        )->assertSee(200);
    }
}
