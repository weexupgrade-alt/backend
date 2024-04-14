<?php

namespace Scope;

use App\BulkStorageBox;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
use Tests\Traits\SignIn;

class BulkStorageBoxDataTypeScopeTest extends TestCase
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
     * @group data-type-scope-bulk-storage-box
     * @return void
     */
    public function testDataTypeScopeBulkStorageBox()
    {
        DB::table('bulk_storage_boxes')->delete();
        DB::table('v2_warehouses_storage_boxes')->delete();

        // 给原本表插入数据，看是否能够查询的到
        DB::table('bulk_storage_boxes')->insert([
            'id' => 1,
            'container_id' => 1,
            'tracking_no' => 'tracking_no_1',
            'boxId' => 'boxId_1',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $result = BulkStorageBox::query()->get();
        $this->assertCount(0, $result);

        // 给新表插入数据
        DB::table('v2_warehouses_storage_boxes')->insert([
            'id' => 1,
            'container_id' => 1,
            'data_type' => 'bulk_commodity',
            'tracking_no' => 'tracking_no_1',
            'boxId' => 'boxId_1',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $result = BulkStorageBox::query()->get();
        $this->assertCount(1, $result);

        // 插入小包的数据看是否能够查询出来
        DB::table('v2_warehouses_storage_boxes')->insert([
            'id' => 2,
            'container_id' => 2,
            'data_type' => 'commodity',
            'tracking_no' => 'tracking_no_1',
            'boxId' => 'boxId_1',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $result = BulkStorageBox::query()->get();
        $this->assertCount(1, $result);

        // 使用 factory 创建数据，看是否能够查出来
        factory(BulkStorageBox::class)->create();
        $result = BulkStorageBox::query()->get();
        $this->assertCount(2, $result);

        $model = new BulkStorageBox();
        $model->id = 3;
        $model->container_id = 1;
        $model->tracking_no = 'tracking_no_1';
        $model->boxId = 'boxId_1';
        $model->created_at = now();
        $model->updated_at = now();
        $model->save();

        $result = BulkStorageBox::query()->get();
        $this->assertCount(3, $result);

        $result = BulkStorageBox::query()->find(3);
        $this->assertEquals('bulk_commodity', $result->data_type);
    }
}
