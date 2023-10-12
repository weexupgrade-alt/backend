<?php

namespace Tests\Feature\Http\Controllers\Bulk;

use App\BulkCommodity;
use App\BulkStorageBox;
use App\BulkStorageBoxItem;
use App\BulkStorageHistory;
use App\BulkWarehouseStorage;
use App\Commodity;
use App\Models\WarehouseStorageTask;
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
}
