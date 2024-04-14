<?php

namespace Tests\Unit\Services\Inventory\Manger;

use App\BulkCommodity;
use App\BulkCommodityWarehouse;
use App\BulkStorageBox;
use App\BulkStorageBoxItem;
use App\BulkWarehouseBox;
use App\BulkWarehousesPutStorageBatch;
use App\BulkWarehouseStorage;
use App\Commodity;
use App\Exceptions\LogicException;
use App\InventoryLog;
use App\Models\WarehousesStorageCommoditiesBacklog;
use App\Models\WarehouseStorageTask;
use App\Services\Inventory\BulkWarehouseManager;
use App\Services\Inventory\Logger\BulkCommodityLogBuilder;
use App\Services\Inventory\Logger\BulkWarehouseEntryLogBuilder;
use App\Services\Inventory\Manager\CommodityManager;
use App\Services\Inventory\WarehouseManager;
use App\User;
use App\Warehouse;
use App\WarehousesStorage;
use App\WarehousesStorageCommodity;
use Database\Seeders\TestingSeeder;
use Godruoyi\Snowflake\LaravelSequenceResolver;
use Godruoyi\Snowflake\Snowflake;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\Cache;
use Mockery\MockInterface;
use Tests\FeatureTestCase;

class BulkWarehouseManagerTest extends FeatureTestCase
{
    use WithFaker;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);

        $user = User::query()->first();
        $this->user = $user;
    }

    public function testPutAway()
    {
        $bulkCommodity = factory(BulkCommodity::class)->create([
            'user_id' => $this->user->id,
        ]);

        factory(BulkWarehouseStorage::class)->create([
            'warehouse_id' => 1,
            'type' => BulkWarehouseStorage::TYPE_BOX,
            'user_id' => null,
            'source' => null,
        ]);

        $buildBox = BulkWarehouseBox::putAwayBuild(
            [
                'barcode' => $bulkCommodity->barCode,
                'count' => 1,
            ],
            1,
            BulkWarehouseStorage::SOURCE_WAREHOUSE_ENTRY,
            123,
            false,
            false
        );
        $storageBatch = factory(BulkWarehousesPutStorageBatch::class)->create([
            'warehouse_id' => 1,
            'user_id' => $this->user->id,
        ]);
        $buildBox->setMeta('storageBatch', $storageBatch);
        $bulkWarehouseManager = new BulkWarehouseManager($buildBox);
        $bulkWarehouseManager->setLogBuilder(new BulkWarehouseEntryLogBuilder());
        $bulkWarehouseManager->putAway();

        // 应当更新了 total_mounted_count
        $this->assertEquals($bulkCommodity->warehouseMountedCount(1), 1);
    }

    public function testOutbound()
    {
        $bulkCommodity = factory(BulkCommodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        factory(BulkStorageBoxItem::class)->create([
            'commodity_id' => $bulkCommodity->id,
            'box_id' => factory(BulkStorageBox::class)->create([
                'container_id' => factory(BulkWarehouseStorage::class)->create([
                    'warehouse_id' => 1,
                    'type' => BulkWarehouseStorage::TYPE_BOX,
                    'user_id' => $this->user->id
                ]),
            ]),
            'mounted_count' => 100,
        ]);
        $bulkCommodity->addWarehouseMountedCount(100, 1);
        // 扣减大宗产品库存
        $box = BulkWarehouseBox::outboundBuild([
            'commodity' => $bulkCommodity,
            'count' => 1
        ], 1);
        $bulkWarehouseManager = new BulkWarehouseManager($box);
        $bulkWarehouseManager->setLogBuilder(new BulkCommodityLogBuilder());
        $bulkWarehouseManager->outbound();

        // 应当更新了 total_mounted_count
        $this->assertEquals($bulkCommodity->warehouseMountedCount(1), 99);
    }
}
