<?php

namespace Http\Controllers\Admin\BulkWarehouseEntriesControllerTests;

use App\BulkCommodity;
use App\BulkWarehouseEntry;
use App\BulkWarehouseEntryBox;
use App\BulkWarehouseEntryBoxItem;
use App\BulkWarehouseStorage;
use App\WarehouseEntry;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;
use Tests\Traits\SignIn;

/**
 * @deprecated
 * 大宗上架改为先清点 后上架，这里的测试用例过时了
 * 将会在：tests/Unit/Controllers/Http/Controllers/Admin/ReturnPlanEntriesControllerTest/StockTakeAndPutAway.php
 */
class PutAwayTest extends TestCase
{
    // 重置数据
//    use DatabaseTransactions;
//
//    // 方便登陆
//    use SignIn;
//
//    protected function setUp(): void
//    {
//        parent::setUp();
//        $this->seed(TestingSeeder::class);
//        $this->mock("user_panel", function ($mock) {
//            $mock->shouldReceive('pushUser')->withAnyArgs();
//            $mock->shouldReceive('getUser')->withAnyArgs();
//            $mock->shouldReceive('getVendorConfig')->withAnyArgs();
//            $mock->shouldReceive('getChargeNames')->withAnyArgs()->andReturn([
//                [
//                    'key' => 'CHARGE_NAME_SHIPPING',
//                    'chinese_name' => 'CHARGE_NAME_SHIPPING',
//                    'name' => 'CHARGE_NAME_SHIPPING',
//                ]
//            ]);
//        });
//        if (!defined('LARAVEL_START')) {
//            define('LARAVEL_START', microtime(true));
//        }
//        $this->artisan('migrate');
//    }
//
//    /**
//     * 测试大宗头程单上架, 上架一个，看下mounted_count是否正确
//     * @test
//     * @group test-bulk-warehouse-entries-put-away-item-mounted-count-ok
//     * @return void
//     */
//    public function testPutAway()
//    {
//        $commodity = factory(BulkCommodity::class)->create([
//            'user_id' => 80000,
//        ]);
//        // 已上架数据
//        $onShelfEntry = factory(BulkWarehouseEntry::class)->create([
//            'warehouse_id' => 1,
//        ]);
//        $onShelfEntryBox = factory(BulkWarehouseEntryBox::class)->create([
//            'entry_id' => $onShelfEntry->id,
//            'boxId' => 1,
//        ]);
//        factory(BulkWarehouseEntryBoxItem::class)->create([
//            'commodity_id' => $commodity->id,
//            'box_id' => $onShelfEntryBox->id,
//        ]);
//        $onShelfEntry->changeState(WarehouseEntry::STATE_ON_SHELVES);
//        // 已上架数据结束
//        $entry = factory(BulkWarehouseEntry::class)->create([
//            'warehouse_id' => 1,
//        ]);
//        $entryBox = factory(BulkWarehouseEntryBox::class)->create([
//            'entry_id' => $entry->id,
//        ]);
//        $entryBoxItem = factory(BulkWarehouseEntryBoxItem::class)->create([
//            'box_id' => $entryBox->id,
//            'commodity_id' => $commodity->id,
//            'count' => 20,
//            'mounted_count' => 0,
//        ]);
//        $storage = factory(BulkWarehouseStorage::class)->create([
//            'user_id' => null,
//            'warehouse_id' => 1,
//            'type' => BulkWarehouseStorage::TYPE_BOX,
//            'source' => 'bulk_warehouse_entry'
//        ]);
//        $url = route('admin.bulk-warehouse-entries.do-put-away');
//
//        $response = $this->adminSignIn()->postJson($url, [
//            'id' => $entry->id,
//            'boxItems' => [
//                [
//                    'id' => $entryBoxItem->id,
//                    'count' => 2,
//                    'commodity_id' => $commodity->id,
//                    'box_id' => $entryBox->id,
//                ]
//            ],
//            'isTruck' => false,
//            'isTransport' => false,
//            'containerStandard' => null,
//        ]);
//        $response->assertOk();
//        $entry->refresh();
//        $this->assertEquals(2, $entry->item_mounted_count);
//    }
//
//    /**
//     * 测试大宗头程单上架, 上架多个商品，看下mounted_count是否正确
//     * @test
//     * @group test-bulk-warehouse-entries-put-away-item-mounted-count-ok
//     * @return void
//     */
//    public function testPutAway2()
//    {
//        $commodity1 = factory(BulkCommodity::class)->create([
//            'user_id' => 80000,
//        ]);
//        $commodity2 = factory(BulkCommodity::class)->create([
//            'user_id' => 80000,
//        ]);
//        // 已上架数据
//        $onShelfEntry = factory(BulkWarehouseEntry::class)->create([
//            'warehouse_id' => 1,
//        ]);
//        $onShelfEntryBox = factory(BulkWarehouseEntryBox::class)->create([
//            'entry_id' => $onShelfEntry->id,
//            'boxId' => 1,
//        ]);
//        factory(BulkWarehouseEntryBoxItem::class)->create([
//            'commodity_id' => $commodity1->id,
//            'box_id' => $onShelfEntryBox->id,
//        ]);
//        factory(BulkWarehouseEntryBoxItem::class)->create([
//            'commodity_id' => $commodity2->id,
//            'box_id' => $onShelfEntryBox->id,
//        ]);
//        $onShelfEntry->changeState(WarehouseEntry::STATE_ON_SHELVES);
//        // 已上架数据结束
//        $entry = factory(BulkWarehouseEntry::class)->create([
//            'warehouse_id' => 1,
//        ]);
//        $entryBox = factory(BulkWarehouseEntryBox::class)->create([
//            'entry_id' => $entry->id,
//        ]);
//        $entryBoxItem1 = factory(BulkWarehouseEntryBoxItem::class)->create([
//            'box_id' => $entryBox->id,
//            'commodity_id' => $commodity1->id,
//            'count' => 20,
//            'mounted_count' => 0,
//        ]);
//        $entryBoxItem2 = factory(BulkWarehouseEntryBoxItem::class)->create([
//            'box_id' => $entryBox->id,
//            'commodity_id' => $commodity2->id,
//            'count' => 20,
//            'mounted_count' => 0,
//        ]);
//
//        factory(BulkWarehouseStorage::class)->createMany([
//            [
//                'user_id' => null,
//                'warehouse_id' => 1,
//                'type' => BulkWarehouseStorage::TYPE_BOX,
//                'source' => 'bulk_warehouse_entry'
//            ],
//            [
//                'user_id' => null,
//                'warehouse_id' => 1,
//                'type' => BulkWarehouseStorage::TYPE_BOX,
//                'source' => 'bulk_warehouse_entry'
//            ]
//        ]);
//
//        $url = route('admin.bulk-warehouse-entries.do-put-away');
//
//        $response = $this->adminSignIn()->postJson($url, [
//            'id' => $entry->id,
//            'boxItems' => [
//                [
//                    'id' => $entryBoxItem1->id,
//                    'count' => 2,
//                    'commodity_id' => $commodity1->id,
//                    'box_id' => $entryBox->id,
//                ],
//                [
//                    'id' => $entryBoxItem2->id,
//                    'count' => 3,
//                    'commodity_id' => $commodity2->id,
//                    'box_id' => $entryBox->id,
//                ]
//            ],
//            'isTruck' => false,
//            'isTransport' => false,
//            'containerStandard' => null,
//        ]);
//        $response->assertOk();
//        $entry->refresh();
//        $this->assertEquals(5, $entry->item_mounted_count);
//    }
}
