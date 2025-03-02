<?php

namespace Tests\Feature\Http\Controllers\Admin;

use App\Commodity;
use App\InboundOrder;
use App\InboundOrderBox;
use App\InboundOrderBoxItem;
use App\InboundOrderStocktake;
use App\InboundOrderStocktakeItem;
use App\Jobs\Inventory\AvaiInventoryIncreaseJob;
use App\Services\Charge\Manager\WarehouseEntry\Official\UnloadingFullManager as OfficialUnloadingFullManager;
use App\Services\Charge\Manager\WarehouseEntry\ThirdParty\UnloadingFullManager as ThirdPartyUnloadingFullManager;
use App\Services\UserPanel\UserPanelService;
use App\Warehouse;
use App\WarehouseStorage;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\Queue;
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
     * 上架前要进行清点
     */
    private function stockTake($entryId, $commodityId, $count, $containerStandard, $hasLiveUnloadingCharge)
    {
        $entry = InboundOrder::query()->find($entryId);
        $commodity = Commodity::find($commodityId);
        // 走请求去创建清点单
        $requestData = [
            'source_id' => $entryId,
            'source_type' => InboundOrderStocktake::SOURCE_TYPE_WAREHOUSE_ENTRIES,
            'container_standard' => $containerStandard,
            'has_live_unloading_charge' => $hasLiveUnloadingCharge,
            'loadType' => $entry->load_type,
            'commodities' => [
                [
                    'length' => $commodity->length,
                    'width' => $commodity->width,
                    'height' => $commodity->height,
                    'weight' => $commodity->weight,
                    'id' => $commodityId,
                    'count' => $count,
                    'unqualified_count' => 0,
                ]
            ],
        ];
        $url = route('admin.warehouse-storage.stock-take');
        $response = $this->adminSignIn()->post($url, $requestData);
        $response->assertOk();
        $stockTake = InboundOrderStocktake::query()->orderByDesc('id')->first();

        return $stockTake->id;
    }

    /**
     * 验证头程计费
     * @group warehouses_storage_3.0
     * @return void
     */
    public function testDoPutAwayCharge()
    {
        \Queue::fake();
        $userId = $this->userId;
        $warehouseId = $this->warehouseId;
        $commodity = factory(Commodity::class)->create([
            'user_id' => $userId,
            'need_measure' => false,
        ]);
        // 已上架数据
        $onShelfEntry = factory(InboundOrder::class)->create([
            'warehouse_id' => 1,
        ]);
        $onShelfEntryBox = factory(InboundOrderBox::class)->create([
            'entry_id' => $onShelfEntry->id,
            'boxId' => 1,
        ]);
        factory(InboundOrderBoxItem::class)->create([
            'commodity_id' => $commodity->id,
            'box_id' => $onShelfEntryBox->id,
        ]);
        $onShelfEntry->changeState(InboundOrder::STATE_ON_SHELVES);
        // 已上架数据结束
        // 查找一个流通区储位
        $storage = WarehouseStorage::query()
            ->where('storage_area', Warehouse::AREA_RACK)
            ->whereNull('commodity_id')
            ->where('warehouse_id', 1)
            ->first();

        $createFactoryWareHouseFunc = function (bool $isOfficialShipper, $entryType, $loadType = null) use ($userId, $warehouseId, $commodity) {
            $entry = factory(InboundOrder::class)->create([
                'user_id' => $userId,
                'warehouse_id' => $warehouseId,
                'entryId' => $this->faker->word(),
                'is_official_shipper' => $isOfficialShipper,
                'entry_type' => $entryType,
                'container_standard' => '',
                'load_type' => $loadType,
            ]);
            $entry = InboundOrder::find($entry->id);
            $entry->state = InboundOrder::STATE_RESERVED;
            $entry->save();
            $warehouseEntryBox = factory(InboundOrderBox::class)->create([
                'entry_id' => $entry->id,
            ]);
            factory(InboundOrderBoxItem::class)->create([
                'commodity_id' => $commodity->id,
                'box_id' => $warehouseEntryBox->id,
            ]);
            return [$entry, $warehouseEntryBox];
        };
        $formatBody = function (int $entryId, int $commodityId, int $warehouseEntryBoxId, string $containerStandard, bool $hasLiveUnloadingCharge) {
            $commodities = $this->formatGetDoPutAwayCommodities($commodityId, "1", $warehouseEntryBoxId);
            return $this->formatGetDoPutAway($entryId, [$commodities], $containerStandard, $hasLiveUnloadingCharge);
        };
        //unloading_official_full,有卸柜费
        $containerStandard = '20GP';
        $hasLiveUnloadingCharge = false;
        list($entry, $warehouseEntryBox) = $createFactoryWareHouseFunc(true, InboundOrder::TYPE_FULL, InboundOrder::LOAD_TYPE_FLOOR);
        // 在上架前要进行清单，
        $stockTakeId = $this->stockTake($entry->id, $commodity->id, 20, $containerStandard, $hasLiveUnloadingCharge);
        // 获取清点详情
        $stockTakeItem = InboundOrderStocktakeItem::query()->where('stocktake_id', $stockTakeId)->first();

        // 即将调用的获取价格表的函数
        $call_arg = [
            OfficialUnloadingFullManager::PACKAGE_NAME_OFFICIAL_FULL,
            UserPanelService::PACKAGE_TYPE_INBOUND_ORDER,
            UserPanelService::CHARGE_TYPE_AT_ONCE,
            $entry->currency,
            $this->userId,
            $this->warehouseId,
            [
                "container_standard" => $containerStandard,
                'arrived_truck_count' => $entry->arrived_truck_count,
                "is_live_unloading" => $hasLiveUnloadingCharge,
                "boxes_count" => $entry->boxes()->count(),
                "skus_count" => 1,
            ]
        ];
        $this->mockUserPanel([], ['getChargePackages' => ['args' => $call_arg]]);
        $response = $this->adminSignIn()->json('POST', $this->uri, [
            'id' => $entry->id,
            'stocktake_id' => $stockTakeId,
            'shelves_data' => [
                [
                    'commodity_id' => $commodity->id,
                    'SKU' => $commodity->SKU,
                    'storage_area' => $storage->storage_area,
                    'container_id' => $storage->container_id,
                    'count' => 20,
                    'maxcount' => '2000',
                    'stocktake_item_id' => $stockTakeItem->id,
                ]
            ],
        ]);
        $response->assertStatus(200);

        //unloading_thirdparty_full,有卸柜费
        list($entry, $warehouseEntryBox) = $createFactoryWareHouseFunc(false, InboundOrder::TYPE_FULL, InboundOrder::LOAD_TYPE_FLOOR);
        // 在上架前要进行清单，
        $stockTakeId = $this->stockTake($entry->id, $commodity->id, 20, $containerStandard, $hasLiveUnloadingCharge);
        // 获取清点详情
        $stockTakeItem = InboundOrderStocktakeItem::query()->where('stocktake_id', $stockTakeId)->first();

        // 即将调用的获取价格表的函数
        $call_arg = [
            ThirdPartyUnloadingFullManager::PACKAGE_NAME_THIRDPARTY_FULL,
            UserPanelService::PACKAGE_TYPE_INBOUND_ORDER,
            UserPanelService::CHARGE_TYPE_AT_ONCE,
            $entry->currency,
            $this->userId,
            $this->warehouseId,
            [
                "container_standard" => $containerStandard,
                'arrived_truck_count' => $entry->arrived_truck_count,
                "is_live_unloading" => $hasLiveUnloadingCharge,
                "boxes_count" => $entry->boxes()->count(),
                "skus_count" => 1,
            ]
        ];
        $this->mockUserPanel([], ['getChargePackages' => ['args' => $call_arg]]);
        $response = $this->adminSignIn()->json('POST', $this->uri, [
            'id' => $entry->id,
            'stocktake_id' => $stockTakeId,
            'shelves_data' => [
                [
                    'commodity_id' => $commodity->id,
                    'SKU' => $commodity->SKU,
                    'storage_area' => $storage->storage_area,
                    'container_id' => $storage->container_id,
                    'count' => 20,
                    'maxcount' => '2000',
                    'stocktake_item_id' => $stockTakeItem->id,
                ]
            ],
        ]);
        $response->assertStatus(200);

        //unloading_official_full,有当场卸柜费
        $hasLiveUnloadingCharge = true;
        list($entry, $warehouseEntryBox) = $createFactoryWareHouseFunc(true, InboundOrder::TYPE_FULL, InboundOrder::LOAD_TYPE_FLOOR);
        // 在上架前要进行清单，
        $stockTakeId = $this->stockTake($entry->id, $commodity->id, 20, $containerStandard, $hasLiveUnloadingCharge);
        // 获取清点详情
        $stockTakeItem = InboundOrderStocktakeItem::query()->where('stocktake_id', $stockTakeId)->first();

        // 即将调用的获取价格表的函数
        $call_arg = [
            OfficialUnloadingFullManager::PACKAGE_NAME_OFFICIAL_FULL,
            UserPanelService::PACKAGE_TYPE_INBOUND_ORDER,
            UserPanelService::CHARGE_TYPE_AT_ONCE,
            $entry->currency,
            $this->userId,
            $this->warehouseId,
            [
                "container_standard" => $containerStandard,
                'arrived_truck_count' => $entry->arrived_truck_count,
                "is_live_unloading" => $hasLiveUnloadingCharge,
                "boxes_count" => $entry->boxes()->count(),
                "skus_count" => 1,
            ]
        ];
        $this->mockUserPanel([], ['getChargePackages' => ['args' => $call_arg]]);
        $response = $this->adminSignIn()->json('POST', $this->uri, [
            'id' => $entry->id,
            'stocktake_id' => $stockTakeId,
            'shelves_data' => [
                [
                    'commodity_id' => $commodity->id,
                    'SKU' => $commodity->SKU,
                    'storage_area' => $storage->storage_area,
                    'container_id' => $storage->container_id,
                    'count' => 20,
                    'maxcount' => '2000',
                    'stocktake_item_id' => $stockTakeItem->id,
                ]
            ],
        ]);
        $response->assertStatus(200);

        //unloading_thirdparty_full,有当场卸柜费
        list($entry, $warehouseEntryBox) = $createFactoryWareHouseFunc(false, InboundOrder::TYPE_FULL, InboundOrder::LOAD_TYPE_FLOOR);
        // 在上架前要进行清单，
        $stockTakeId = $this->stockTake($entry->id, $commodity->id, 20, $containerStandard, $hasLiveUnloadingCharge);
        // 获取清点详情
        $stockTakeItem = InboundOrderStocktakeItem::query()->where('stocktake_id', $stockTakeId)->first();

        // 即将调用的获取价格表的函数
        $call_arg = [
            ThirdPartyUnloadingFullManager::PACKAGE_NAME_THIRDPARTY_FULL,
            UserPanelService::PACKAGE_TYPE_INBOUND_ORDER,
            UserPanelService::CHARGE_TYPE_AT_ONCE,
            $entry->currency,
            $this->userId,
            $this->warehouseId,
            [
                "container_standard" => $containerStandard,
                'arrived_truck_count' => $entry->arrived_truck_count,
                "is_live_unloading" => $hasLiveUnloadingCharge,
                "boxes_count" => $entry->boxes()->count(),
                "skus_count" => 1,
            ]
        ];
        $this->mockUserPanel([], ['getChargePackages' => ['args' => $call_arg]]);
        $response = $this->adminSignIn()->json('POST', $this->uri, [
            'id' => $entry->id,
            'stocktake_id' => $stockTakeId,
            'shelves_data' => [
                [
                    'commodity_id' => $commodity->id,
                    'SKU' => $commodity->SKU,
                    'storage_area' => $storage->storage_area,
                    'container_id' => $storage->container_id,
                    'count' => 20,
                    'maxcount' => '2000',
                    'stocktake_item_id' => $stockTakeItem->id,
                ]
            ],
        ]);
        $response->assertStatus(200);

        //unloading_thirdparty_full,有卸柜费
        list($entry, $warehouseEntryBox) = $createFactoryWareHouseFunc(false, InboundOrder::TYPE_FULL, InboundOrder::LOAD_TYPE_PALLET);
        // 在上架前要进行清单，
        $stockTakeId = $this->stockTake($entry->id, $commodity->id, 20, $containerStandard, $hasLiveUnloadingCharge);
        // 获取清点详情
        $stockTakeItem = InboundOrderStocktakeItem::query()->where('stocktake_id', $stockTakeId)->first();

        // 即将调用的获取价格表的函数
        $call_arg = [
            ThirdPartyUnloadingFullManager::PACKAGE_NAME_THIRDPARTY_FULL,
            UserPanelService::PACKAGE_TYPE_INBOUND_ORDER,
            UserPanelService::CHARGE_TYPE_AT_ONCE,
            $entry->currency,
            $this->userId,
            $this->warehouseId,
            [
                "container_standard" => $containerStandard,
                'arrived_truck_count' => $entry->arrived_truck_count,
                "is_live_unloading" => $hasLiveUnloadingCharge,
                "boxes_count" => $entry->boxes()->count(),
                "skus_count" => 1,
            ]
        ];
        $this->mockUserPanel([], ['getChargePackages' => ['args' => $call_arg]]);
        $response = $this->adminSignIn()->json('POST', $this->uri, [
            'id' => $entry->id,
            'stocktake_id' => $stockTakeId,
            'shelves_data' => [
                [
                    'commodity_id' => $commodity->id,
                    'SKU' => $commodity->SKU,
                    'storage_area' => $storage->storage_area,
                    'container_id' => $storage->container_id,
                    'count' => 20,
                    'maxcount' => '2000',
                    'stocktake_item_id' => $stockTakeItem->id,
                ]
            ],
        ]);
        $response->assertStatus(200);

        Queue::assertPushed(function (AvaiInventoryIncreaseJob $job) {
            // 之所以用 < 判断，是因为在前面调用 finish 方法时就分发了，所以到这里断言时刻，一定小于 now + 60s, 但是不会差太多，断言大于 now + 58s
            return $job->delay < now()->addSeconds(60) && $job->delay > now()->addSeconds(58);
        });
    }
}
