<?php

namespace Tests\Feature\Http\Controllers\Admin;

use App\Commodity;
use App\WarehouseEntry;
use App\WarehouseEntryBox;
use App\WarehouseEntryBoxItem;
use App\WarehouseInventoryLog;
use App\WarehousesStorage;
use App\WarehousesStorageCommodity;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Testing\Assert;
use Tests\FeatureTestCase;

/**
 * original_file = /www/zipto/app/Http/Controllers/Admin/WarehouseEntriesController.php
 */
class WarehouseEntriesControllerPutAwayTest extends FeatureTestCase
{
    use DatabaseTransactions;
    use WithFaker;

    private int $userId = 80000;
    private int $warehouseId = 1;

    private string $uri = 'admin/warehouse-entries/put-away';


    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
        $this->mockMessageServer();
    }

    /**
     * doPutAway 提交的bodyJSON数组格式
     * @param int $entryId 头程ID
     * @param array $commodities 上架产品信息
     * @param string|null $containerStandard 整柜规格
     * @param bool $hasLiveUnloadingCharge 是否收取当场卸柜费
     * @return array
     */
    private function formatGetDoPutAway(int $entryId, array $commodities, string|null $containerStandard, bool $hasLiveUnloadingCharge)
    {
        return [
            'id' => $entryId,
            'commodities' => $commodities,
            'containerStandard' => $containerStandard,
            'hasLiveUnloadingCharge' => $hasLiveUnloadingCharge,
        ];
    }

    /**
     * doPutAway 提交的bodyJSON.commodities数组格式
     * @param int $commodityId
     * @param string $count
     * @param int $warehouseEntryBoxId
     * @return array
     */
    private function formatGetDoPutAwayCommodities(int $commodityId, string $count, int $warehouseEntryBoxId)
    {
        return [
            'id' => $commodityId,
            'count' => $count,
            'unqualified_count' => 0,
            'boxid' => $warehouseEntryBoxId,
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
     * 验证头程计费
     * @group warehouses_storage_3.0
     * @return void
     */
    public function testDoPutAwayCharge()
    {
        $userId = $this->userId;
        $warehouseId = $this->warehouseId;
        $commodity = factory(Commodity::class)->create([
            'user_id' => $userId
        ]);
        $createFactoryWareHouseFunc = function (bool $isOfficialShipper, $entryType) use ($userId, $warehouseId, $commodity) {
            $entry = factory(WarehouseEntry::class)->create([
                'user_id' => $userId,
                'warehouse_id' => $warehouseId,
                'entryId' => $this->faker->word(),
                'is_official_shipper' => $isOfficialShipper,
                'entry_type' => $entryType,
            ]);
            $entry = WarehouseEntry::find($entry->id);
            $entry->state = WarehouseEntry::STATE_RESERVED;
            $entry->save();
            $warehouseEntryBox = factory(WarehouseEntryBox::class)->create([
                'entry_id' => $entry->id,
            ]);
            factory(WarehouseEntryBoxItem::class)->create([
                'commodity_id' => $commodity->id,
                'box_id' => $warehouseEntryBox->id,
            ]);
            return [$entry, $warehouseEntryBox];
        };
        $formatBody = function (int $entryId, int $commodityId, int $warehouseEntryBoxId, string $containerStandard, bool $hasLiveUnloadingCharge) {
            $commodities = $this->formatGetDoPutAwayCommodities($commodityId, "1", $warehouseEntryBoxId);
            return $this->formatGetDoPutAway($entryId, [$commodities], $containerStandard, $hasLiveUnloadingCharge);
        };
        $warehouseStorage = factory(WarehousesStorage::class, 10)->create([
            'warehouse_id' => $warehouseId,
            'commodity_id' => null,
        ]);
        $this->mockDispatch($warehouseStorage->toArray(), []);

        //unloading_official_full,有卸柜费
        $containerStandard = '20GP';
        $hasLiveUnloadingCharge = false;
        list($entry, $warehouseEntryBox) = $createFactoryWareHouseFunc(true, WarehouseEntry::TYPE_FULL);
        $body = $formatBody($entry->id, $commodity->id, $warehouseEntryBox->id, $containerStandard, $hasLiveUnloadingCharge);
        $response = $this->adminSignIn()->json('POST', $this->uri, $body);
        $response->assertStatus(200);
        $chargeDetails = $entry->chargeDetails()->getResults()->toArray();
        Assert::assertNotEmpty($chargeDetails);
        Assert::assertEquals(true, $this->checkChargeExist($chargeDetails, '卸柜费'));

        //unloading_thirdparty_full,有卸柜费
        list($entry, $warehouseEntryBox) = $createFactoryWareHouseFunc(false, WarehouseEntry::TYPE_FULL);
        $body = $formatBody($entry->id, $commodity->id, $warehouseEntryBox->id, $containerStandard, $hasLiveUnloadingCharge);
        $response = $this->adminSignIn()->json('POST', $this->uri, $body);
        $response->assertStatus(200);
        $chargeDetails = $entry->chargeDetails()->getResults()->toArray();
        Assert::assertNotEmpty($chargeDetails);
        Assert::assertEquals(true, $this->checkChargeExist($chargeDetails, '卸柜费'));

        //unloading_official_full,有当场卸柜费
        $hasLiveUnloadingCharge = true;
        list($entry, $warehouseEntryBox) = $createFactoryWareHouseFunc(true, WarehouseEntry::TYPE_FULL);
        $body = $formatBody($entry->id, $commodity->id, $warehouseEntryBox->id, $containerStandard, $hasLiveUnloadingCharge);
        $response = $this->adminSignIn()->json('POST', $this->uri, $body);
        $response->assertStatus(200);
        $chargeDetails = $entry->chargeDetails()->getResults()->toArray();
        Assert::assertNotEmpty($chargeDetails);
        Assert::assertEquals(true, $this->checkChargeExist($chargeDetails, '当场卸柜费'));

        //unloading_thirdparty_full,有当场卸柜费
        list($entry, $warehouseEntryBox) = $createFactoryWareHouseFunc(false, WarehouseEntry::TYPE_FULL);
        $body = $formatBody($entry->id, $commodity->id, $warehouseEntryBox->id, $containerStandard, $hasLiveUnloadingCharge);
        $response = $this->adminSignIn()->json('POST', $this->uri, $body);
        $response->assertStatus(200);
        $chargeDetails = $entry->chargeDetails()->getResults()->toArray();
        Assert::assertNotEmpty($chargeDetails);
        Assert::assertEquals(true, $this->checkChargeExist($chargeDetails, '当场卸柜费'));
    }

    /**
     * 验证头程入库多次上架库存增加/出入库日志/入库单状态
     * @group warehouses_storage_3.0
     * @return void
     */
    public function testDoPutAwayInventory()
    {
        $userId = $this->userId;
        $warehouseId = $this->warehouseId;
        $commodity = factory(Commodity::class)->create([
            'user_id' => $userId
        ]);
        $entry = factory(WarehouseEntry::class)->create([
            'user_id' => $userId,
            'warehouse_id' => $warehouseId,
            'entryId' => $this->faker->word(),
            'is_official_shipper' => false,
            'entry_type' => WarehouseEntry::TYPE_EXPRESS,
        ]);
        $entry = WarehouseEntry::find($entry->id);
        $entry->state = WarehouseEntry::STATE_SHIPPING;
        $entry->save();
        $warehouseEntryBox = factory(WarehouseEntryBox::class)->create([
            'entry_id' => $entry->id,
        ]);
        factory(WarehouseEntryBoxItem::class)->create([
            'commodity_id' => $commodity->id,
            'box_id' => $warehouseEntryBox->id,
        ]);
        $warehouseStorage = factory(WarehousesStorage::class, 10)->create([
            'warehouse_id' => $warehouseId,
            'commodity_id' => null,
        ]);
        $this->mockDispatch($warehouseStorage->toArray(), []);

        $mountedCount = 1;
        $commodities = $this->formatGetDoPutAwayCommodities($commodity->id, $mountedCount, $warehouseEntryBox->id);
        $commodities = [$commodities];
        $body = $this->formatGetDoPutAway($entry->id, $commodities, null, false);

        //初次上架
        $response = $this->adminSignIn()->json('POST', $this->uri, $body);
        $response->assertStatus(200);

        //验证库存是否正常增加
        $newMountedCount = WarehousesStorageCommodity::where(['commodity_id' => $commodity->id])->sum('mounted_count');
        Assert::assertEquals($newMountedCount, $mountedCount);

        //验证出入库日志上架总数
        $log = WarehouseInventoryLog::where([
            'commodity_id' => $commodity->id,
            'user_id' => $this->userId,
            'warehouse_id' => $this->warehouseId
        ])->orderByDesc("id")->get();
        Assert::assertEquals(1, $log->count());
        Assert::assertEquals($mountedCount, $log[0]["total_quantity"]);

        //验证有占用到储位
        $containers = WarehousesStorage::where([
            'commodity_id' => $commodity->id,
            'warehouse_id' => $this->warehouseId
        ])->whereNotNull('container_id')->get();
        Assert::assertEquals($containers->count(), count($commodities));
        $containerId = $containers[0]['container_id'];

        //入库单状态验证
        $entry = WarehouseEntry::find($entry->id);
        Assert::assertEquals($entry->state, WarehouseEntry::STATE_ON_SHELVES);

        //多次上架
        $response = $this->adminSignIn()->json('POST', $this->uri, $body);
        $response->assertStatus(200);

        //验证库存是增加+1
        $mountedCount += 1;
        $newMountedCount = WarehousesStorageCommodity::where(['commodity_id' => $commodity->id])->sum('mounted_count');
        Assert::assertEquals($newMountedCount, $mountedCount);

        //验证再次上架储位不变化
        $containers = WarehousesStorage::where(['commodity_id' => $commodity->id, 'warehouse_id' => $this->warehouseId])->whereNotNull('container_id')->get();
        Assert::assertEquals($containers->count(), count($commodities));
        Assert::assertEquals($containerId, $containers[0]['container_id']);

        //入库单状态验证
        $entry = WarehouseEntry::find($entry->id);
        Assert::assertEquals($entry->state, WarehouseEntry::STATE_ON_SHELVES);
    }
}
