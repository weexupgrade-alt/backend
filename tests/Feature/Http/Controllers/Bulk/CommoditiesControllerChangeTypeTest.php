<?php

namespace Tests\Feature\Http\Controllers\Bulk;

use App\BulkCommodity;
use App\BulkStorageBox;
use App\BulkStorageBoxItem;
use App\BulkStorageHistory;
use App\BulkWarehouseStorage;
use App\Commodity;
use App\User;
use App\WarehouseInventoryLog;
use App\WarehousesStorage;
use App\WarehousesStorageCommodity;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Testing\Assert;
use Tests\FeatureTestCase;

/**
 * original_file = /www/zipto/app/Http/Controllers/Bulk/CommoditiesController.php
 */
class CommoditiesControllerChangeTypeTest extends FeatureTestCase
{
    use DatabaseTransactions;

    private int $userId = 80000;
    private int $warehouseId = 1;

    private string $uri = 'bulk-service/commodities/%s/change-type';


    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
        $userInfo = User::where(['id' => 80000])->first();
        $this->signIn($userInfo);
        $this->mockMessageServer();
    }

    /**
     * ChangeType 提交的JSON格式
     * @param int $mountedCount
     * @return array
     */
    private function formatGetChangeTypeBody(int $count)
    {
        return [
            'count' => $count,
        ];
    }

    /**
     * @param array $chargeDetails
     * @param string $chargeName
     * @return bool
     */
    private function checkChargeExist(array $chargeDetails, string $chargeName)
    {
        foreach ($chargeDetails as $chargeVal) {
            if (isset($chargeVal['name']) && $chargeVal['name'] == $chargeName) {
                return true;
            }
        }
        return false;
    }

    /**
     * 构造数据
     * @return void
     */
    private function factoryChangeType(int $mountedCount = 1)
    {
        $userId = $this->userId;
        $warehouseId = $this->warehouseId;
        $bulkCommodity = factory(BulkCommodity::class)->create([
            'user_id' => $userId,
        ]);
        $bulkWarehouseStorage = factory(BulkWarehouseStorage::class)->create([
            'warehouse_id' => $warehouseId,
            'type' => BulkWarehouseStorage::TYPE_BOX,
            'user_id' => $userId
        ]);
        $bulkStorageBox = factory(BulkStorageBox::class)->create([
            'container_id' => $bulkWarehouseStorage->id,
        ]);
        $bulkStorageBoxItem = factory(BulkStorageBoxItem::class)->create([
            'box_id' => $bulkStorageBox->id,
            'commodity_id' => $bulkCommodity->id,
            'mounted_count' => $mountedCount,
        ]);
        factory(BulkStorageHistory::class)->create([
            'container_id' => $bulkWarehouseStorage->id,
            'released_at' => null,
            'user_id' => $userId
        ]);
        $warehouseStorage = factory(WarehousesStorage::class, 10)->create([
            'warehouse_id' => $warehouseId,
            'commodity_id' => null,
        ]);
        $this->mockDispatch($warehouseStorage->toArray(), []);
        return [$bulkCommodity, $bulkStorageBoxItem];
    }

    /**
     * 验证正常计费
     * @group warehouses_storage_3.0
     * @return void
     */
    public function testChangeTypeCharge()
    {
        list($bulkCommodity, ,) = $this->factoryChangeType();
        $body = $this->formatGetChangeTypeBody(1);
        $response = $this->json('PATCH', sprintf($this->uri, $bulkCommodity->id), $body);
        $response->assertStatus(200);

        $chargeDetails = $bulkCommodity->chargeDetails()->getResults()->toArray();
        Assert::assertNotEmpty($chargeDetails);
        Assert::assertEquals(true, $this->checkChargeExist($chargeDetails, '换标费'));
    }

    /**
     * 验证大宗产品库存扣减验证/上架时间转移验证
     * 验证小包产品库存增加/出入库日志/正常占用储位验证
     *
     * @group warehouses_storage_3.0
     * @return void
     */
    public function testChangeTypeInventory()
    {
        $mountedCount = 10;
        list($bulkCommodity, $bulkStorageBoxItem) = $this->factoryChangeType($mountedCount);
        $changeTypeCount = 1;
        $mountedCount -= $changeTypeCount;
        $body = $this->formatGetChangeTypeBody($changeTypeCount);
        $response = $this->json('PATCH', sprintf($this->uri, $bulkCommodity->id), $body);
        $response->assertStatus(200);

        //验证大宗产品库存扣减验证-1
        $bulkStorageBoxItems = BulkStorageBoxItem::where(['commodity_id' => $bulkCommodity->id])->get();
        Assert::assertEquals($bulkStorageBoxItems->sum('mounted_count'), $mountedCount);

        //验证是否有正常新增小包产品
        $commoditys = Commodity::where([
            'user_id' => $this->userId,
            'SKU' => $bulkCommodity->SKU,
        ])->get();
        Assert::assertEquals($commoditys->count(), $changeTypeCount);
        $commodityId = $commoditys[0]->id;

        //验证小包产品库存是否正常+1
        $warehousesStorageCommoditys = WarehousesStorageCommodity::where(['commodity_id' => $commodityId])->get();
        Assert::assertEquals($warehousesStorageCommoditys->sum('mounted_count'), $changeTypeCount);

        //验证小包产品出入库日志上架总数
        $log = WarehouseInventoryLog::where([
            'commodity_id' => $commodityId,
            'user_id' => $this->userId,
            'warehouse_id' => $this->warehouseId
        ])->orderByDesc("id")->get();
        Assert::assertEquals(1, $log->count());
        Assert::assertEquals($changeTypeCount, $log[0]["total_quantity"]);

        //验证小包产品还是有占用到储位
        $containers = WarehousesStorage::where([
            'commodity_id' => $commodityId,
            'warehouse_id' => $this->warehouseId
        ])->whereNotNull('container_id')->get();
        Assert::assertEquals($containers->count(), 1);

        //验证上架时间转移
        Assert::assertEquals($warehousesStorageCommoditys[0]->put_on_at, $bulkStorageBoxItems[0]->put_on_at);
    }
}
