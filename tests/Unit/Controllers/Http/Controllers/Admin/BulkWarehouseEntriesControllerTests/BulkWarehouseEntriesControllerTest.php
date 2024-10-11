<?php

namespace Tests\Unit\Controllers\Http\Controllers\Admin\BulkWarehouseEntriesControllerTests;

use App\AdminUser;
use App\BulkCommodity;
use App\BulkStorageBox;
use App\BulkStorageBoxItem;
use App\BulkWarehouseStorage;
use App\Warehouse;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Traits\SignIn;

class BulkWarehouseEntriesControllerTest extends \Tests\TestCase
{
    // 重置数据
    use DatabaseTransactions;

    // 方便登陆
    use SignIn;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mock("user_panel", function ($mock) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
            $mock->shouldReceive('getUser')->withAnyArgs();
            $mock->shouldReceive('getVendorConfig')->withAnyArgs();
            $mock->shouldReceive('getChargeNames')->withAnyArgs()->andReturn([
                [
                    'key' => 'CHARGE_NAME_SHIPPING',
                    'chinese_name' => 'CHARGE_NAME_SHIPPING',
                    'name' => 'CHARGE_NAME_SHIPPING',
                ]
            ]);
        });
    }

    /**
     * 大宗库存SKU批量查询
     * @test
     * @group zpc-0604
     * @return void
     */
//    public function testWarehouseCommodityBatchSkuQuery()
//    {
//        $warehouse = factory(Warehouse::class)->create();
//
//        $adminUser = AdminUser::query()->first();
//        $adminUser->default_warehouse = $warehouse->id;
//
//        $commodity = [
//            factory(BulkCommodity::class)->create([
//                'SKU' => 'COM_SKU_01',
//                'barCode' => 'COM_CODE_01',
//            ]),
//            factory(BulkCommodity::class)->create([
//                'SKU' => "COM_SKU_02",
//                'barCode' => 'COM_CODE_02',
//            ]),
//        ];
//
//        $bulkWarehouseStore = factory(BulkWarehouseStorage::class)->create([
//            'warehouse_id' => $warehouse->id,
//        ]);
//
//        $storageBox = factory(BulkStorageBox::class)->create([
//            'container_id' => $bulkWarehouseStore->id,
//        ]);
//
//        $storageBoxItem = [
//            factory(BulkStorageBoxItem::class)->create([
//                'box_id' => $storageBox->id,
//                'commodity_id' => $commodity[0]->id,
//            ]),
//            factory(BulkStorageBoxItem::class)->create([
//                'box_id' => $storageBox->id,
//                'commodity_id' => $commodity[1]->id,
//            ]),
//        ];
//
//        // 开始进行查询, 查询一个
//        $this->adminSignIn();
//        $response = $this->get('/admin/bulk-commodities-stock?' . http_build_query([
//                'multiSkuOrBarCode' => $commodity[0]->SKU,
//            ]));
//
//        $response->assertOk();
//        $content = json_decode($response->content(), true);
//        $this->assertEquals(1, $content['data']['total']);
//
//        // 查询多个
//        $response = $this->get('/admin/bulk-commodities-stock?' . http_build_query([
//                'multiSkuOrBarCode' => $commodity[0]->SKU . ',' . $commodity[1]->SKU,
//            ]));
//
//        $response->assertOk();
//        $content = json_decode($response->content(), true);
//        $this->assertEquals(2, $content['data']['total']);
//    }
}
