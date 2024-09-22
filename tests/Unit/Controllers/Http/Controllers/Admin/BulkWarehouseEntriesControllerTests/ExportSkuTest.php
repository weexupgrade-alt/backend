<?php

namespace Tests\Unit\Controllers\Http\Controllers\Admin\BulkWarehouseEntriesControllerTests;

use App\BulkCommodity;
use App\BulkWarehouseEntry;
use App\BulkWarehouseEntryBox;
use App\BulkWarehouseEntryBoxItem;
use App\Services\ExcelWriter\WarehouseEntryWriter;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;
use Tests\Traits\SignIn;

class ExportSkuTest extends TestCase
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
     * @test
     * @group unit-http-admin-bulk-warehouse-entries-controller
     * @return void
     */
    public function testExportSku()
    {
        $this->adminSignIn();
        $commodityList = [
            'com1' => factory(BulkCommodity::class)->create([
                'user_id' => 80000,
            ]),
            'com2' => factory(BulkCommodity::class)->create([
                'user_id' => 80000,
            ])
        ];
        // 组织一下测试数据
        $order = factory(BulkWarehouseEntry::class)->create([
            'warehouse_id' => 1,
            'user_id' => 80000,
        ]);
        $box = factory(BulkWarehouseEntryBox::class)->create([
           'entry_id' => $order->id,
        ]);
        factory(BulkWarehouseEntryBoxItem::class)->create([
            'box_id' => $box->id,
            'commodity_id' => $commodityList['com1']->id,
        ]);
        factory(BulkWarehouseEntryBoxItem::class)->create([
            'box_id' => $box->id,
            'commodity_id' => $commodityList['com2']->id,
        ]);
        $order->load('items');
        $order = collect([$order]);
        $entries = BulkWarehouseEntry::getFirstPutOnTimeBatch($order);

        $export = (new WarehouseEntryWriter($entries, '大宗头程单导出'));
        $exportData = $export->toDataArray();
        $order = $order->first()->load('items.commodity');
        $commoditySku = '';
        foreach ($order->items as $boxItem) {
            $commoditySku .= $boxItem->commodity->SKU . '*' . $boxItem->count . ';';
        }
        // 查看到导出的数据中是否有SKU * 数量;
        $this->assertEquals($exportData[0][9], $commoditySku);
    }
}
