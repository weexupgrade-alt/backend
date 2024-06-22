<?php

namespace Tests\Feature\Admin;

use App\AdminRole;
use App\AdminUser;
use App\BulkCommodity;
use App\BulkCommodityWarehouse;
use App\BulkStorageBox;
use App\BulkStorageBoxItem;
use App\BulkWarehouseStorage;
use App\User;
use Carbon\Carbon;
use Database\Seeders\AdminUserSeeder;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\FeatureTestCase;
use Tests\TestCase;
use Tests\Traits\SignIn;

class BulkScatteredPutAwayControllerTest extends FeatureTestCase
{
    use DatabaseTransactions;
    use SignIn;

    private $user = null;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
        $this->user = User::query()->first();
    }

    /**
     * 零星上下架查询时，能得到储位及其库存数量
     */
    public function testQueryCheckContainerMountedCount()
    {
        $bulkCommodity = factory(BulkCommodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        $bulkWarehouseStorage = factory(BulkWarehouseStorage::class)->create([
            'warehouse_id' => 1,
            'type' => BulkWarehouseStorage::TYPE_BOX,
            'user_id' => $this->user->id
        ]);
        $bulkStorageBox = factory(BulkStorageBox::class)->create([
            'container_id' => $bulkWarehouseStorage->id,
        ]);
        factory(BulkStorageBoxItem::class)->create([
            'commodity_id' => $bulkCommodity->id,
            'box_id' => $bulkStorageBox->id,
            'mounted_count' => 100,
        ]);
        $response = $this->adminSignIn()->get(route('admin.bulk-scattered.query', [
            'warehouseId' => 1,
            'barCode' => $bulkCommodity->barCode,
        ]));
        $response->assertStatus(200)->assertJsonFragment([
            'mounted_count' => 100,
        ]);

        $response->assertStatus(200)->assertJsonFragment([
            'container_id' => $bulkWarehouseStorage->refresh()->join_container_id,
        ]);
    }
}
