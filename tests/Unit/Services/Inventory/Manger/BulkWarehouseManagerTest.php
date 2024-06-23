<?php

namespace Tests\Unit\Services\Inventory\Manger;

use App\BulkCommodity;
use App\BulkStorageBox;
use App\BulkStorageBoxItem;
use App\BulkWarehouseBox;
use App\BulkWarehousesPutStorageBatch;
use App\BulkWarehouseStorage;
use App\InventoryLog;
use App\Services\Inventory\BulkWarehouseManager;
use App\Services\Inventory\Logger\BulkWarehouseOutboundLogBuilder;
use App\Services\Inventory\Logger\BulkWarehousePutAwayLogBuilder;
use App\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;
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
        $bulkWarehouseManager->setLogBuilder(new BulkWarehousePutAwayLogBuilder('commodity', InventoryLog::CHANGE_METHOD_BULK_WARE_HOUSE_ENTRY));
        $bulkWarehouseManager->putAway();

        // 应当更新了 total_mounted_count
        $this->assertEquals($bulkCommodity->warehouseMountedCount(1), 1);
    }

    /**
     * @whj-notice 非转运的出库，已经不是通过构建 BulkWarehouseBox 来出库了，而是通过生成下架方案来出库
     * 所以对于非转运，这个测试用例已经不适用
     *
     * 对于转运，将以何种方式出库，还不是太明确，所以后续还需回顾
     */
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
        $bulkWarehouseManager->setLogBuilder(new BulkWarehouseOutboundLogBuilder('commodity', 'test-deduce'));
        $bulkWarehouseManager->outbound();

        // 应当更新了 total_mounted_count
        $this->assertEquals($bulkCommodity->warehouseMountedCount(1), 99);
    }
}
