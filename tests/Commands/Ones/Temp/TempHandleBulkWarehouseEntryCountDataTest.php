<?php

namespace Ones\Temp;

use App\Commodity;
use App\WarehouseEntry;
use App\WarehouseEntryBox;
use App\WarehouseEntryBoxItem;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\WithFaker;
use Mockery\MockInterface;
use Tests\TestCase;
use Tests\Traits\SignIn;

class TempHandleBulkWarehouseEntryCountDataTest extends TestCase
{
    // 回滚测试数据
    use DatabaseTransactions;
    // 方便生成fake数据
    use WithFaker;
    // 方便登录
    use SignIn;

//    protected function setUp(): void
//    {
//        parent::setUp();
//        $this->artisan('migrate');
//        $this->seed(TestingSeeder::class);
//        $this->partialMock("user_panel", function (MockInterface $mock) {
//            $mock->shouldReceive('pushUser')->withAnyArgs();
//            $mock->shouldReceive('getOneDiscount')->withAnyArgs();
//            $mock->shouldReceive('getDiscount')->withAnyArgs();
//            $mock->shouldReceive('getUser')->withAnyArgs();
//            $mock->shouldReceive('pay')->withAnyArgs();
//            $mock->shouldReceive('getVendorConfig')->withAnyArgs();
//            $mock->shouldReceive('getChargeNames')->withAnyArgs()->andReturn([
//                [
//                    'key' => 'CHARGE_NAME_SHIPPING',
//                    'chinese_name' => '运费',
//                    'name' => 'SHIPPING'
//                ],
//                [
//                    'key' => 'CHARGE_NAME_SHIPPING_ADDITIONAL',
//                    'chinese_name' => '运费附加费',
//                    'name' => 'SHIPPING_ADDITIONAL'
//                ],
//                [
//                    'key' => 'CHARGE_NAME_SIGCON',
//                    'chinese_name' => '签收费',
//                    'name' => 'SIGCON'
//                ],
//                [
//                    'key' => 'CHARGE_NAME_HANDLE',
//                    'chinese_name' => '处理费',
//                    'name' => 'HANDLE'
//                ],
//                [
//                    'key' => 'CHARGE_NAME_PACKING',
//                    'chinese_name' => '包材费',
//                    'name' => 'PACKING'
//                ],
//                [
//                    'key' => 'CHARGE_NAME_SERVICE',
//                    'chinese_name' => '服务费',
//                    'name' => 'SERVICE'
//                ],
//                [
//                    'key' => 'CHARGE_NAME_FUEL',
//                    'chinese_name' => '燃油费',
//                    'name' => 'FUEL'
//                ],
//                [
//                    'key' => 'CHARGE_NAME_CHANGE_BARCODE',
//                    'chinese_name' => '换标费',
//                    'name' => 'CHANGE_BARCODE'
//                ],
//                [
//                    'key' => 'CHARGE_NAME_LATE_PAYMENT',
//                    'chinese_name' => '滞纳金',
//                    'name' => 'LATE_PAYMENT'
//                ],
//                [
//                    'key' => 'CHARGE_NAME_CATEGORY',
//                    'chinese_name' => '品类费',
//                    'name' => 'CATEGORY'
//                ],
//                [
//                    'key' => 'CHARGE_NAME_STORAGE',
//                    'chinese_name' => '仓储费',
//                    'name' => 'STORAGE'
//                ],
//                [
//                    'key' => 'CHARGE_NAME_STORAGE_BUSY_SEASON_ADDITIONAL',
//                    'chinese_name' => '仓储旺季附加费',
//                    'name' => 'STORAGE_BUSY_SEASON_ADDITIONAL'
//                ],
//                [
//                    'key' => 'CHARGE_NAME_DISCARD',
//                    'chinese_name' => '弃置费',
//                    'name' => 'DISCARD'
//                ],
//                [
//                    'key' => 'CHARGE_NAME_TAKE_PHOTO',
//                    'chinese_name' => '拍照费',
//                    'name' => 'TAKE_PHOTO'
//                ],
//                [
//                    'key' => 'CHARGE_NAME_PICKUP_SELF',
//                    'chinese_name' => '自提费',
//                    'name' => 'PICKUP_SELF'
//                ],
//                [
//                    'key' => 'CHARGE_NAME_CHECK',
//                    'chinese_name' => '清点费',
//                    'name' => 'CHECK'
//                ],
//                [
//                    'key' => 'CHARGE_NAME_INBOUND_FIRST',
//                    'chinese_name' => '优先入库费',
//                    'name' => 'INBOUND_FIRST'
//                ],
//                [
//                    'key' => 'CHARGE_NAME_OUTBOUND_FIRST',
//                    'chinese_name' => '优先出库费',
//                    'name' => 'OUTBOUND_FIRST'
//                ],
//                [
//                    'key' => 'CHARGE_NAME_HANDLE_TIMEOUT',
//                    'chinese_name' => '延迟处理费',
//                    'name' => 'HANDLE_TIMEOUT'
//                ],
//                [
//                    'key' => 'CHARGE_NAME_UNLOADING',
//                    'chinese_name' => '卸柜费',
//                    'name' => 'UNLOADING'
//                ],
//                [
//                    'key' => 'CHARGE_NAME_LIVE_UNLOADING',
//                    'chinese_name' => '当场卸柜费',
//                    'name' => 'LIVE_UNLOADING'
//                ],
//                [
//                    'key' => 'CHARGE_NAME_UNLOADING_BOXES',
//                    'chinese_name' => '卸柜箱数附加费',
//                    'name' => 'UNLOADING_BOXES'
//                ],
//                [
//                    'key' => 'CHARGE_NAME_UNLOADING_SKUS',
//                    'chinese_name' => '卸柜SKU附加费',
//                    'name' => 'UNLOADING_SKUS'
//                ],
//                [
//                    'key' => 'CHARGE_NAME_RESIDENCE',
//                    'chinese_name' => '住宅地址附加费',
//                    'name' => 'RESIDENCE'
//                ],
//                [
//                    'key' => 'CHARGE_NAME_OVER_LONG',
//                    'chinese_name' => '超长附加费',
//                    'name' => 'OVER_LONG'
//                ],
//                [
//                    'key' => 'CHARGE_NAME_OVER_WEIGHT',
//                    'chinese_name' => '超重附加费',
//                    'name' => 'OVER_WEIGHT'
//                ],
//                [
//                    'key' => 'CHARGE_NAME_OVER_LARGE',
//                    'chinese_name' => '超大件附加费',
//                    'name' => 'OVER_LARGE'
//                ],
//                [
//                    'key' => 'CHARGE_NAME_ADDRESS_REMOTE',
//                    'chinese_name' => '偏远地址附加费',
//                    'name' => 'ADDRESS_REMOTE'
//                ],
//                [
//                    'key' => 'CHARGE_NAME_OVER_CHANNEL',
//                    'chinese_name' => '超渠道附加费',
//                    'name' => 'OVER_CHANNEL'
//                ],
//                [
//                    'key' => 'CHARGE_NAME_ABNORMITY',
//                    'chinese_name' => '异形附加费',
//                    'name' => 'ABNORMITY'
//                ],
//                [
//                    'key' => 'CHARGE_NAME_DANGER',
//                    'chinese_name' => '危险品附加费',
//                    'name' => 'DANGER'
//                ],
//                [
//                    'key' => 'CHARGE_NAME_BUSY_SEASON',
//                    'chinese_name' => '旺季附加费',
//                    'name' => 'BUSY_SEASON'
//                ],
//                [
//                    'key' => 'CHARGE_NAME_REFUSE_BACK',
//                    'chinese_name' => '拒收/召回费',
//                    'name' => 'REFUSE_BACK'
//                ],
//                [
//                    'key' => 'CHARGE_NAME_RETURN_BACK',
//                    'chinese_name' => '无法派送退回费',
//                    'name' => 'RETURN_BACK'
//                ],
//                [
//                    'key' => 'CHARGE_NAME_ADDRESS_CHARGE',
//                    'chinese_name' => '地址校验更改费',
//                    'name' => 'ADDRESS_CHARGE'
//                ],
//                [
//                    'key' => 'CHARGE_NAME_CALSUR',
//                    'chinese_name' => '加州地区附加费',
//                    'name' => 'CALSUR'
//                ]
//            ]);
//        });
//    }
//
//    /**
//     * @test
//     * @group test-temp-handle-bulk-warehouse-entry-count-data
//     * @return void
//     */
//    public function testTempHandleBulkWarehouseEntryCountData()
//    {
//        // 构造测试内容
//        $entry = factory(WarehouseEntry::class)->create([
//            'warehouse_id' => 1
//        ]);
//        $box = factory(WarehouseEntryBox::class)->create([
//            'entry_id' => $entry->id,
//        ]);
//        factory(WarehouseEntryBoxItem::class)->create([
//            'box_id' => $box->id,
//            'count' => 40,
//            'commodity_id' => factory(Commodity::class)->create()->id
//        ]);
//
//        $this->artisan('ones:temp:temp-handle-bulk-warehouse-entry-count-data');
//
//        $entry->refresh();
//        $this->assertEquals(40, $entry->item_count);
//    }
}
