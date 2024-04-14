<?php

namespace Scope;

use App\BulkStorageBoxItem;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
use Tests\Traits\SignIn;

class BulkStorageBoxItemDataTypeScopeTest extends TestCase
{
    use WithFaker;
    use DatabaseTransactions;
    use SignIn;

    public function setUp(): void
    {
        parent::setUp();
        if (!defined('LARAVEL_START')) {
            define('LARAVEL_START', microtime(true));
        }

        $this->mock("user_panel", function ($mock) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
            $mock->shouldReceive('getUser')->withAnyArgs();
            $mock->shouldReceive('getUsers')->withAnyArgs();
            $mock->shouldReceive('getVendorConfig')->withAnyArgs();
            $mock->shouldReceive('getChargeNames')->withAnyArgs()->andReturn([
                [
                    'key' => 'CHARGE_NAME_SHIPPING',
                    'chinese_name' => '运费',
                ],
                [
                    'key' => 'CHARGE_NAME_SIGCON',
                    'chinese_name' => '签收费',
                ],
                [
                    'key' => 'CHARGE_NAME_HANDLE',
                    'chinese_name' => '处理费',
                ],
                [
                    'key' => 'CHARGE_NAME_PACKING',
                    'chinese_name' => '包材费',
                ],
                [
                    'key' => 'CHARGE_NAME_SERVICE',
                    'chinese_name' => '服务费',
                ],
                [
                    'key' => 'CHARGE_NAME_FUEL',
                    'chinese_name' => '燃油费',
                ],
                [
                    'key' => 'CHARGE_NAME_ADDRESS_REMOTE',
                    'chinese_name' => '偏远地址附加费',
                ],
                [
                    'key' => 'CHARGE_NAME_OVER_LONG',
                    'chinese_name' => '超长附加费',
                ],
                [
                    'key' => 'CHARGE_NAME_OVER_WEIGHT',
                    'chinese_name' => '超重附加费',
                ],
                [
                    'key' => 'CHARGE_NAME_OVER_LARGE',
                    'chinese_name' => '超大件附加费',
                ],
                [
                    'key' => 'CHARGE_NAME_BUSY_SEASON',
                    'chinese_name' => '旺季附加费',
                ],
                [
                    'key' => 'CHARGE_NAME_CALSUR',
                    'chinese_name' => '加州地区附加费',
                ]
            ]);
        });

        $this->artisan('migrate');
    }

    /**
     * @group commodity-storage-merge
     * @group data-type-scope-bulk-storage-box-item
     * @return void
     */
    public function testDataTypeScopeBulkStorageBoxItem()
    {
        DB::table('bulk_storage_boxes')->delete();
        DB::table('bulk_storage_box_items')->delete();
        DB::table('v2_warehouses_storage_boxes')->delete();
        DB::table('v2_warehouses_storage_box_commodities')->delete();

        // 原表插入一条数据
        DB::table('bulk_storage_boxes')->insert([
            [
                'id' => 1,
                'container_id' => 1,
                'tracking_no' => 'tracking_no_' . 1,
                'boxId' => 'boxId_' . 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]
        ]);
        DB::table('bulk_storage_box_items')->insert([
            'id' => 1,
            'commodity_type' => 'bulk_commodity',
            'commodity_id' => 1,
            'count' => 1,
            'created_at' => now(),
            'updated_at' => now(),
            'box_id' => 1,
            'mounted_count' => 1,
            'put_on_at' => now(),
            'last_executed_at' => now(),
            'last_paid_at' => now(),
            'next_paid_at' => now(),
            'storage_batch_id' => 1,
        ]);
        // 进行一次查询
        $result = BulkStorageBoxItem::query()->get();
        $this->assertCount(0, $result);

        // 往新表里面插入数据
        // 原表插入一条数据
        DB::table('v2_warehouses_storage_boxes')->insert([
            [
                'id' => 1,
                'data_type' => 'bulk_commodity',
                'container_id' => 1,
                'tracking_no' => 'tracking_no_' . 1,
                'boxId' => 'boxId_' . 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]
        ]);
        DB::table('v2_warehouses_storage_box_commodities')->insert([
            'id' => 1,
            'data_type' => 'bulk_commodity',
            'commodity_type' => 'bulk_commodity',
            'commodity_id' => 1,
            'count' => 1,
            'created_at' => now(),
            'updated_at' => now(),
            'box_id' => 1,
            'mounted_count' => 1,
            'put_on_at' => now(),
            'last_executed_at' => now(),
            'last_paid_at' => now(),
            'next_paid_at' => now(),
            'storage_batch_id' => 1,
        ]);
        // 进行一次查询
        $result = BulkStorageBoxItem::query()->get();
        $this->assertCount(1, $result);

        // 插入一个小包的
        DB::table('v2_warehouses_storage_box_commodities')->insert([
            'id' => 2,
            'data_type' => 'commodity',
            'commodity_type' => 'commodity',
            'commodity_id' => 2,
            'count' => 2,
            'created_at' => now(),
            'updated_at' => now(),
            'box_id' => 2,
            'mounted_count' => 2,
            'put_on_at' => now(),
            'last_executed_at' => now(),
            'last_paid_at' => now(),
            'next_paid_at' => now(),
            'storage_batch_id' => 2,
        ]);
        $result = BulkStorageBoxItem::query()->get();
        $this->assertCount(1, $result);

        factory(BulkStorageBoxItem::class)->create();
        $result = BulkStorageBoxItem::query()->get();
        $this->assertCount(2, $result);

        $model = new BulkStorageBoxItem();
        $model->id = 3;
        $model->commodity_type = 'bulk_commodity';
        $model->commodity_id = 1;
        $model->count = 1;
        $model->created_at = now();
        $model->updated_at = now();
        $model->box_id = 1;
        $model->mounted_count = 1;
        $model->put_on_at = now();
        $model->last_executed_at = now();
        $model->last_paid_at = now();
        $model->next_paid_at = now();
        $model->storage_batch_id = 1;
        $model->save();

        $result = BulkStorageBoxItem::query()->get();
        $this->assertCount(3, $result);

        $result = BulkStorageBoxItem::query()->find(3);
        $this->assertEquals('bulk_commodity', $result->data_type);
    }
}
