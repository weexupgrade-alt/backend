<?php

namespace Http\Controllers\Api\V2\WarehouseEntriesController;

use App\BulkCommodity;
use App\BulkWarehouseEntry;
use App\Commodity;
use App\User;
use App\WarehouseEntry;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;
use Tests\Traits\SignIn;

class StoreTest extends TestCase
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
     * @test
     * 测试api接口创建大宗头程 item_count 数量是否正确
     * @group test-api-bulk-warehouse-entry-store-item-count-ok
     * @group zpc-test-231227
     */
    public function testApiBulkWarehouseEntryStoreItemCount()
    {
        $user = User::query()->find(80000);
        $url = route('api.v2.bulk-warehouse-entries.store');
        // 整理一下数据
        $commodity1 = factory(BulkCommodity::class)->create([
            'user_id' => 80000,
        ]);
        $commodity2 = factory(BulkCommodity::class)->create([
            'user_id' => 80000,
        ]);

        // 整理请求数据
        $request = [
            'isOfficialShipper' => false,
            'entryType' => 'express',
            'trackingNumber' => 'zxczxc',
            'commercialInvoiceUrl' => null,
            'packingListUrl' => null,
            'customsFileUrl' => null,
            'boxes' => [
                [
                    'box_id' => 1,
                    'items' => [
                        [
                            'id' => $commodity1->id,
                            'count' => 2,
                        ]
                    ]
                ],
                [
                    'box_id' => 2,
                    'items' => [
                        [
                            'id' => $commodity2->id,
                            'count' => 3,
                        ]
                    ]
                ]
            ],
        ];
        $response = $this->apiSignIn($user)->post($url, $request);
        $response->assertOk();
        // 看下头程单 item_count 数量是否正确
        $entry = BulkWarehouseEntry::query()->where('user_id', 80000)->orderByDesc('id')->first();
        $this->assertEquals(5, $entry->item_count);
    }

    /**
     * @test
     * 测试api接口创建小包头程 item_count 数量是否正确
     * @group test-api-warehouse-entry-store-item-count-ok
     * @group zpc-test-231227
     */
    public function testApiWarehouseEntryStoreItemCount()
    {
        $user = User::query()->find(80000);
        $url = route('api.v2.warehouse-entries.store');
        // 整理一下数据
        $commodity1 = factory(Commodity::class)->create([
            'user_id' => 80000,
        ]);
        $commodity2 = factory(Commodity::class)->create([
            'user_id' => 80000,
        ]);

        // 整理请求数据
        $request = [
            'isOfficialShipper' => false,
            'entryType' => 'express',
            'trackingNumber' => 'zxczxc',
            'commercialInvoiceUrl' => null,
            'packingListUrl' => null,
            'customsFileUrl' => null,
            'boxes' => [
                [
                    'box_id' => 1,
                    'items' => [
                        [
                            'id' => $commodity1->id,
                            'count' => 2,
                        ]
                    ]
                ],
                [
                    'box_id' => 2,
                    'items' => [
                        [
                            'id' => $commodity2->id,
                            'count' => 3,
                        ]
                    ]
                ]
            ],
        ];
        $response = $this->apiSignIn($user)->post($url, $request);
        $response->assertOk();
        // 看下头程单 item_count 数量是否正确
        $entry = WarehouseEntry::query()->where('user_id', 80000)->orderByDesc('id')->first();
        $this->assertEquals(5, $entry->item_count);
    }
}
