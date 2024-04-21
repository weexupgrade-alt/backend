<?php

namespace Scope;

use App\BulkCommodity;
use App\Commodity;
use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
use Tests\Traits\SignIn;

class BulkCommodityDataTypeScopeTest extends TestCase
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
     * @group data-type-scope-bulk-commodity
     * @return void
     */
    public function testDataTypeScopeBulkCommodity()
    {
        factory(User::class)->create([
            'id' => 80000,
            'default_warehouse' => 1,
        ]);

        DB::table('bulk_commodities')->delete();
        DB::table('v2_commodities')->delete();

        // 旧表插入数据
        DB::table('bulk_commodities')->insert([
            'id' => 1,
            'SKU' => 'SKU',
            'barCode' => 'barCode',
            'declareEnglishName' => 'declareEnglishName',
            'declareChineseName' => 'declareChineseName',
            'description' => 'description',
            'declareValue' => 10.00,
            'weight' => 10,
            'width' => 10,
            'height' => 10,
            'length' => 20,
            'platformSKU' => 'platformSKU',
            'hsCode' => 'hsCode',
            'provenance' => 'provenance',
            'hasBattery' => false,
            'state' => 'enabled',
            'image' => null,
            'url' => null,
            'category_id' => 1,
            'sorting_count' => 0,
            'user_id' => 80000,
            'created_at' => now(),
            'updated_at' => now(),
            'lower_than' => 1,
        ]);
        $result = BulkCommodity::query()->get();
        $this->assertCount(0, $result);

        // 新表插入数据
        DB::table('v2_commodities')->insert([
            'id' => 1,
            'data_type' => 'bulk_commodity',
            'SKU' => 'SKU',
            'barCode' => 'barCode',
            'declareEnglishName' => 'declareEnglishName',
            'declareChineseName' => 'declareChineseName',
            'description' => 'description',
            'declareValue' => 10.00,
            'weight' => 10,
            'width' => 10,
            'height' => 10,
            'length' => 20,
            'platformSKU' => 'platformSKU',
            'hsCode' => 'hsCode',
            'provenance' => 'provenance',
            'hasBattery' => false,
            'state' => 'enabled',
            'image' => null,
            'url' => null,
            'category_id' => 1,
            'sorting_count' => 0,
            'user_id' => 80000,
            'created_at' => now(),
            'updated_at' => now(),
            'lower_than' => 1,
        ]);
        $result = BulkCommodity::query()->get();
        $this->assertCount(1, $result);

        // 插入个大宗的数据, 应该查不到
        DB::table('v2_commodities')->insert([
            'id' => 2,
            'data_type' => 'commodity',
            'SKU' => 'SKU',
            'barCode' => 'barCode',
            'declareEnglishName' => 'declareEnglishName',
            'declareChineseName' => 'declareChineseName',
            'description' => 'description',
            'declareValue' => 10.00,
            'weight' => 10,
            'width' => 10,
            'height' => 10,
            'length' => 20,
            'platformSKU' => 'platformSKU',
            'hsCode' => 'hsCode',
            'provenance' => 'provenance',
            'hasBattery' => false,
            'state' => 'enabled',
            'image' => null,
            'url' => null,
            'category_id' => 1,
            'sorting_count' => 0,
            'user_id' => 80000,
            'created_at' => now(),
            'updated_at' => now(),
            'lower_than' => 1,
        ]);
        $result = BulkCommodity::query()->get();
        $this->assertCount(1, $result);

        // 测试 factory 创建
        factory(BulkCommodity::class)->create([
            'user_id' => 80000,
        ]);
        $result = BulkCommodity::query()->get();
        $this->assertCount(2, $result);

        // 测试 model 插入数据
        $model = new BulkCommodity();
        $model->id = 3;
        $model->SKU = 'SKU';
        $model->barCode = 'barCode';
        $model->declareEnglishName = 'declareEnglishName';
        $model->declareChineseName = 'declareChineseName';
        $model->description = 'description';
        $model->declareValue = 10.00;
        $model->weight = 10;
        $model->width = 10;
        $model->height = 10;
        $model->length = 20;
        $model->platformSKU = 'platformSKU';
        $model->hsCode = 'hsCode';
        $model->provenance = 'provenance';
        $model->hasBattery = false;
        $model->state = 'enabled';
        $model->image = null;
        $model->url = null;
        $model->category_id = 1;
        $model->sorting_count = 0;
        $model->user_id = 80000;
        $model->created_at = now();
        $model->updated_at = now();
        $model->lower_than = 1;
        $model->save();

        $result = BulkCommodity::query()->get();
        $this->assertCount(3, $result);
    }
}
