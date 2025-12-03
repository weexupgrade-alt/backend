<?php

namespace Http\Controllers\Home\WarehouseEntriesControllerTest;

use App\Commodity;
use App\InboundOrder;
use App\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\old\TestCase;
use Tests\old\Traits\SignIn;

class StoreTest extends TestCase
{
    // 重置数据
    use RefreshDatabase;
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
     * 先测试一个普通的创建入库单主要看下 item_count 写入是否正常
     * @group test-warehouse-entry-store-item-count-ok
     * @group zpc-test-231227
     */
    public function testWarehouseEntryStoreItemCountOk(): void
    {
        $user = User::query()->find(80000);
        $url = route('home.warehouse-entries.store');
        // 整理一下数据
        $commodity1 = factory(Commodity::class)->create([
            'user_id' => 80000,
        ]);
        $commodity2 = factory(Commodity::class)->create([
            'user_id' => 80000,
        ]);

        // 整理请求数据
        $request = [
            'data' => [
                'isOfficialShipper' => false,
                'entryType' => 'express',
                'trackingNumber' => 'zxczxc',
                'commercialInvoiceUrl' => null,
                'packingListUrl' => null,
                'customsFileUrl' => null,
                'warehouseId' => 1,
                'boxes' => [
                    [
                        'box_id' => 1,
                        'count' => 1,
                        'items' => [
                            [
                                'id' => $commodity1->id,
                                'count' => 2,
                            ]
                        ]
                    ],
                    [
                        'box_id' => 2,
                        'count' => 1,
                        'items' => [
                            [
                                'id' => $commodity2->id,
                                'count' => 3,
                            ]
                        ]
                    ]
                ],
            ],
        ];
        $response = $this->signIn($user)->post($url, $request);
        $response->assertOk();
        // 看下头程单 item_count 数量是否正确
        $entry = InboundOrder::query()->where('user_id', 80000)->orderByDesc('id')->first();
        $this->assertEquals(5, $entry->item_count);

        // 好，创建没问题， item_count 成功写入，那么试一下修改，修改头程单的时候，item_count 是否会自动更新
        $url = '/home/warehouse-entries/' . $entry->id;
        // 整理修改数据
        $request = [
            'data' => [
                'isOfficialShipper' => false,
                'entryType' => 'express',
                'trackingNumber' => 'zxczxc',
                'commercialInvoiceUrl' => null,
                'packingListUrl' => null,
                'customsFileUrl' => null,
                'warehouseId' => 1,
                'boxes' => [
                    [
                        'box_id' => 1,
                        'count' => 1,
                        'items' => [
                            [
                                'id' => $commodity1->id,
                                'count' => 12,
                            ]
                        ]
                    ],
                    [
                        'box_id' => 2,
                        'count' => 1,
                        'items' => [
                            [
                                'id' => $commodity2->id,
                                'count' => 13,
                            ]
                        ]
                    ]
                ],
            ],
        ];
        $response = $this->signIn($user)->patch($url, $request);
        $response->assertOk();
        $entry->refresh();
        // 验证下数据准确性
        $this->assertEquals(25, $entry->item_count);
    }
}
