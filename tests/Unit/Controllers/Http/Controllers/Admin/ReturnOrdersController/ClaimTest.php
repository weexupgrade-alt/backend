<?php

namespace Http\Controllers\Admin\ReturnOrdersController;

use App\Commodity;
use App\InventoryLog;
use App\OutboundOrder;
use App\User;
use App\Warehouse;
use App\WarehouseCommoditiesArea;
use App\WarehouseEntry;
use App\WarehouseEntryBox;
use App\WarehouseEntryBoxItem;
use App\WarehouseStorage;
use App\WarehouseStorageBoxCommodity;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;
use Tests\Traits\SignIn;

class ClaimTest extends TestCase
{
    // 重置数据
    use DatabaseTransactions;
    // 方便登陆
    use SignIn;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mock("user_panel", function ($mock) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
            $mock->shouldReceive('getUser')->withAnyArgs();
            $mock->shouldReceive('getVendorConfig')->withAnyArgs();
            $mock->shouldReceive('pay')->withAnyArgs();
            $mock->shouldReceive('getChargeNames')->withAnyArgs()->andReturn([
                [
                    'key' => 'CHARGE_NAME_SHIPPING',
                    'chinese_name' => 'CHARGE_NAME_SHIPPING',
                    'name' => 'CHARGE_NAME_SHIPPING',
                ],
                [
                    'key' => 'CHARGE_NAME_HANDLE',
                    'chinese_name' => 'CHARGE_NAME_HANDLE',
                    'name' => 'CHARGE_NAME_HANDLE',
                ],
            ]);
        });
        if (!defined('LARAVEL_START')) {
            define('LARAVEL_START', microtime(true));
        }
        $this->artisan('migrate');
    }

    /**
     * @group test-claim-put-away-ok
     * @test
     * @return void
     * @throws \Exception
     */
//    public function testClaimPutAway()
//    {
//        $user = User::query()->find(80000);
//        $user->can_claim = true;
//        $user->save();
//
//        // 整理测试数据
//        $commodity1 = factory(Commodity::class)->create();
//        // 查找一个流通区储位
//        $storage = WarehousesStorage::query()
//            ->where('storage_area', Warehouse::AREA_RACK)
//            ->whereNull('commodity_id')
//            ->where('warehouse_id', 1)
//            ->first();
//        $order = factory(OutboundOrder::class)->create([
//            'user_id' => 80000,
//            'warehouse_id' => 1,
//        ]);
//        // 整理需要上架的商品数据
//        $requestData = [
//            'id' => $order->id,
//        ];
//        $shelvesData = [
//            [
//                'commodity_id' => $commodity1->id,
//                'SKU' => $commodity1->SKU,
//                'storage_area' => $storage->storage_area,
//                'container_id' => $storage->container_id,
//                'count' => '20',
//                'maxcount' => '20',
//            ]
//        ];
//        $requestData['shelves_data'] = $shelvesData;
//
//        $url = '/admin/return-orders/claim';
//        $response = $this->adminSignIn()->post($url, $requestData);
////        $content = json_decode($response->content(), true);
//        $response->assertOk();
//
//        // 首次上架成功，查看一些相关数据是否成功写入
//        // 首先查看储位是否被占用
//        $storage->refresh();
//        $this->assertEquals($commodity1->id, $storage->commodity_id);
//        $this->assertEquals(20, $storage->maxcount);
//        $this->assertEquals(20, $storage->total_mounted_count);
//        // 批次是否成功被创建
//        $warehouseStorageCommodity = WarehousesStorageCommodity::query()
//            ->where('container_id', $storage->container_id)
//            ->where('commodity_id', $commodity1->id)
//            ->first();
//
//        if (empty($warehouseStorageCommodity)) {
//            throw new \Exception('批次创建失败');
//        }
//        $this->assertEquals($warehouseStorageCommodity->id, $storage->take_batch_id);
//        $this->assertEquals($warehouseStorageCommodity->put_on_at, $storage->take_batch_time);
//        // 批次数据是否正确
//        $this->assertEquals(InventoryLog::CHANGE_METHOD_RETURN_CLAIM, $warehouseStorageCommodity->source);
//        $this->assertEquals(20, $warehouseStorageCommodity->count);
//        $this->assertEquals($warehouseStorageCommodity->storage_area, $storage->storage_area);
//
//        // 查看发货区域表是否正常创建
//        $warehouseCommodityArea = WarehouseCommoditiesArea::query()
//            ->where('commodity_id', $commodity1->id)
//            ->where('warehouse_id', 1)
//            ->first();
//        if (empty($warehouseCommodityArea)) {
//            throw new \Exception('生成发货区域失败');
//        }
//        $this->assertEquals(Warehouse::AREA_RACK, $warehouseCommodityArea->storage_area);
//
//        /**
//         * 首次上架成功，继续测试后续上架
//         */
//        // 整理新的头程数据
//        $entry = factory(WarehouseEntry::class)->create([
//            'warehouse_id' => 1,
//        ]);
//        $warehouseEntryBox = factory(WarehouseEntryBox::class)->create([
//            'entry_id' => $entry->id,
//        ]);
//        $warehouseEntryBoxItem = factory(WarehouseEntryBoxItem::class)->create([
//            'box_id' => $warehouseEntryBox->id,
//            'commodity_id' => $commodity1->id,
//        ]);
//        // 查找一个密集区储位
//        $storage = WarehousesStorage::query()
//            ->where('storage_area', Warehouse::AREA_STACK)
//            ->whereNull('commodity_id')
//            ->where('warehouse_id', 1)
//            ->first();
//        // 整理需要上架的商品数据
//        $requestData = [
//            'id' => $order->id,
//        ];
//        $shelvesData = [
//            [
//                'commodity_id' => $commodity1->id,
//                'SKU' => $commodity1->SKU,
//                'storage_area' => $storage->storage_area,
//                'container_id' => $storage->container_id,
//                'count' => 10,
//                'maxcount' => '30',
//            ]
//        ];
//        $requestData['shelves_data'] = $shelvesData;
//
//        $response = $this->adminSignIn()->post($url, $requestData);
//        $response->assertOk();
//        // 首先查看储位是否被占用
//        $storage->refresh();
//        $this->assertEquals($commodity1->id, $storage->commodity_id);
//        $this->assertEquals(30, $storage->maxcount);
//        $this->assertEquals(10, $storage->total_mounted_count);
//        // 批次是否成功被创建
//        $warehouseStorageCommodity = WarehousesStorageCommodity::query()
//            ->where('container_id', $storage->container_id)
//            ->where('commodity_id', $commodity1->id)
//            ->first();
//
//        if (empty($warehouseStorageCommodity)) {
//            throw new \Exception('批次创建失败');
//        }
//        // 批次数据是否正确
//        $this->assertEquals(InventoryLog::CHANGE_METHOD_RETURN_CLAIM, $warehouseStorageCommodity->source);
//        $this->assertEquals(10, $warehouseStorageCommodity->count);
//
//        // 查看发货区域表是否正常创建
//        $warehouseCommodityArea = WarehouseCommoditiesArea::query()
//            ->where('commodity_id', $commodity1->id)
//            ->where('warehouse_id', 1)
//            ->first();
//        $this->assertEquals(Warehouse::AREA_RACK, $warehouseCommodityArea->storage_area);
//
//        /**
//         * 测试同一密集区，继续上架
//         */
//        // 整理新的头程数据
//        // 沿用之前密集区储位
//        // 整理需要上架的商品数据
//        $requestData = [
//            'id' => $order->id,
//        ];
//        $shelvesData = [
//            [
//                'commodity_id' => $commodity1->id,
//                'SKU' => $commodity1->SKU,
//                'storage_area' => $storage->storage_area,
//                'container_id' => $storage->container_id,
//                'count' => 5,
//                'maxcount' => '40',
//            ]
//        ];
//        $requestData['shelves_data'] = $shelvesData;
//
//        $this->adminSignIn()->post($url, $requestData)->assertOk();
//        // 首先查看储位是否被占用
//        $storage->refresh();
//        $this->assertEquals($commodity1->id, $storage->commodity_id);
//        $this->assertEquals(40, $storage->maxcount);
//        $this->assertEquals(15, $storage->total_mounted_count);
//        // 批次是否成功被创建
//        $warehouseStorageCommodity = WarehousesStorageCommodity::query()
//            ->where('container_id', $storage->container_id)
//            ->where('commodity_id', $commodity1->id)
//            ->where('storage_area', $storage->storage_area)
//            ->orderBy('id', 'desc')
//            ->first();
//
//        if (empty($warehouseStorageCommodity)) {
//            throw new \Exception('批次创建失败');
//        }
//        // 批次数据是否正确
//        $this->assertEquals(InventoryLog::CHANGE_METHOD_RETURN_CLAIM, $warehouseStorageCommodity->source);
//        $this->assertEquals(5, $warehouseStorageCommodity->count);
//
//        // 查看发货区域表是否正常创建
//        $warehouseCommodityArea = WarehouseCommoditiesArea::query()
//            ->where('commodity_id', $commodity1->id)
//            ->where('warehouse_id', 1)
//            ->first();
//        $this->assertEquals(Warehouse::AREA_RACK, $warehouseCommodityArea->storage_area);
//    }
}
