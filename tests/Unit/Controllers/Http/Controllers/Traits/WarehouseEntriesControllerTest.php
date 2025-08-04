<?php

namespace Http\Controllers\Traits;

use App\Commodity;
use App\InboundOrder;
use App\InboundOrderBox;
use App\InboundOrderBoxItem;
use App\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;
use Tests\Traits\SignIn;
use Tests\Unit\Services\GeneralParameterValidationParamsTest;

// @codingStandardsIgnoreStart
class WarehouseEntriesControllerTest extends TestCase
{
    use DatabaseTransactions;
    use SignIn;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mock("user_panel", function ($mock) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
            $mock->shouldReceive('getUser')->withAnyArgs();
        });
        if (!defined('LARAVEL_START')) {
            define('LARAVEL_START', microtime(true));
        }
    }

    /**
     * @test
     * @group api-params-validate-query
     * @return void
     */
    public function testShow()
    {
        $user = User::query()->find(80000);
        $entry = factory(InboundOrder::class)->create([
            'user_id' => 80000,
        ]);

        $api = $this->signIn($user);
        $response = $api->get(route('home.warehouse-entries.show', ['warehouse_entry' => 'asd']));
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('id 必须是个整数', $content['message']);

        $response = $api->get(route('home.warehouse-entries.show', ['warehouse_entry' => '123']));
        $response->assertStatus(200);
        $response = $api->get(route('home.warehouse-entries.show', ['warehouse_entry' => $entry->id]));
        $response->assertStatus(200);
    }

    /**
     * @test
     * @group api-params-validate-query
     * @return void
     */
    public function testIndex()
    {
        $user = User::query()->find(80000);
        $entry = factory(InboundOrder::class)->create([
            'user_id' => 80000,
        ]);
        $api = $this->signIn($user);

        $response = $api->get(route('home.warehouse-entries.index'));
        $response->assertOk();

        $response = $api->get(route('home.warehouse-entries.index', [
            'warehouseId' => 'asdasd'
        ]));
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('warehouse id 必须是个整数', $content['message']);

        $response = $api->get(route('home.warehouse-entries.index', [
            'warehouseId' => '1'
        ]));
        $response->assertOk();

        $response = $api->get(route('home.warehouse-entries.index', [
            'warehouseId' => 1
        ]));
        $response->assertOk();

        $response = $api->get(route('home.warehouse-entries.index', [
            'exportExcel' => 'asdasd'
        ]));
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('选定的 export excel 是无效的', $content['message']);

        $response = $api->get(route('home.warehouse-entries.index', [
            'state' => 'asdasd'
        ]));
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('选定的 状态 是无效的', $content['message']);

        $response = $api->get(route('home.warehouse-entries.index', [
            'state' => 'draft',
            'entryId' => 'A232,A345',
            'isTransport' => 'asdasd',
        ]));
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('选定的 is transport 是无效的', $content['message']);

        $response = $api->get(route('home.warehouse-entries.index', [
            'state' => 'draft',
            'entryId' => 'A232,A345',
            'isTransport' => false,
            'filterZeroBoxEntry' => 'asdasd',
        ]));
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('选定的 filter zero box entry 是无效的', $content['message']);

        $response = $api->get(route('home.warehouse-entries.index', [
            'state' => 'draft',
            'entryId' => 'A232,A345',
            'isTransport' => false,
            'filterZeroBoxEntry' => false,
            'isOfficialShipper' => 'asdasd',
        ]));
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('选定的 is official shipper 是无效的', $content['message']);

        $response = $api->get(route('home.warehouse-entries.index', [
            'state' => 'draft',
            'entryId' => 'A232,A345',
            'isTransport' => false,
            'filterZeroBoxEntry' => false,
            'isOfficialShipper' => false,
            'entryType' => '123123',
        ]));
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('entry type 必须全部由字母字符构成。', $content['message']);

        // 验证一下日期范围
        foreach (GeneralParameterValidationParamsTest::validateRangeDateErrorCondition() as $key => $value) {
            $request = [
                'state' => 'draft',
                'entryId' => 'A232,A345',
                'isTransport' => false,
                'filterZeroBoxEntry' => false,
                'isOfficialShipper' => false,
                'entryType' => '',
                'queryDateRange' => $key,
            ];
            $response = $api->get(route('home.warehouse-entries.index', $request));
            $content = json_decode($response->content(), true);
            $this->assertEquals($value, $content['message']);
        }

        $response = $api->get(route('home.warehouse-entries.index', [
            'state' => 'draft',
            'entryId' => 'A232,A345',
            'isTransport' => false,
            'filterZeroBoxEntry' => false,
            'isOfficialShipper' => false,
            'entryType' => '',
            'queryDateRange' => GeneralParameterValidationParamsTest::validateRangeDateSuccessCondition(),
        ]));
        $response->assertStatus(200);
        $commodity = factory(Commodity::class)->create([
            'user_id' => 80000,
            'SKU' => 'test-select-2020'
        ]);
        $commodity2 = factory(Commodity::class)->create([
            'user_id' => 80000,
            'SKU' => 'test-select-2021'
        ]);
        $entry = factory(InboundOrder::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
        ]);
        $entry2 = factory(InboundOrder::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
        ]);
        $box1 = factory(InboundOrderBox::class)->create([
            'entry_id' => $entry->id,
        ]);
        $box2 = factory(InboundOrderBox::class)->create([
            'entry_id' => $entry2->id,
        ]);
        factory(InboundOrderBoxItem::class)->create([
            'commodity_id' => $commodity->id,
            'box_id' => $box1->id,
            'real_count' => 100,
            'unqualified_count' => 200,
        ]);
        factory(InboundOrderBoxItem::class)->create([
            'commodity_id' => $commodity2->id,
            'box_id' => $box2->id,
            'real_count' => 100,
            'unqualified_count' => 200,
        ]);
        // 根据 SKU 查询
        $response = $api->json(
            'GET',
            route('home.warehouse-entries.index'),
            [
                'multiSkuOrBarCode' => $commodity->SKU,
            ]
        );
        $response->assertStatus(200);
        $response->assertSee($entry->id);
    }

    public function testPrintsWarehouseEntrySuccessfully()
    {
        $commodityList = [
            'com1' => factory(Commodity::class)->create([
                'user_id' => 80000,
            ]),
            'com2' => factory(Commodity::class)->create([
                'user_id' => 80000,
            ])
        ];
        // 组织一下测试数据
        $warehouseEntry = factory(InboundOrder::class)->create([
            'warehouse_id' => 1,
            'user_id'      => 80000,
        ]);
        $box = factory(InboundOrderBox::class)->create([
            'entry_id' => $warehouseEntry->id,
        ]);
        factory(InboundOrderBoxItem::class)->create([
            'box_id'       => $box->id,
            'commodity_id' => $commodityList['com1']->id,
        ]);
        factory(InboundOrderBoxItem::class)->create([
            'box_id'       => $box->id,
            'commodity_id' => $commodityList['com2']->id,
        ]);
        $user = User::query()->find(80000);
        $response = $this->signIn($user)->get(route('home.warehouse-entries.print', ['id' => $warehouseEntry->id]));

        $response->assertStatus(200);
        $response->assertJsonStructure([
            'data' => [
                'warehouse_entry' => [
                    'id',
                    'entryId',
                    'trackingNumber',
                    'boxes' => [
                        '*' => [
                            'id',
                            'boxId',
                            'entry_id',
                            'box_dns1d',
                            'items' => [
                                '*' => [
                                    'id',
                                    'commodity_id',
                                    'box_id',
                                    'imageUrl',
                                    'commodity' => [
                                        'id',
                                        'SKU',
                                        'barCode',
                                        'declareEnglishName',
                                        'declareChineseName',
                                        'imageUrl'
                                    ]
                                ]
                            ]
                        ]
                    ]
                ],
                'datetime',
                'address' => [
                    'id',
                    'street1',
                    'street2'
                ]
            ],
            'meta',
            'message',
            'code'
        ]);
    }

    /**
     * @test
     * @group api-params-validate-query
     * @return void
     */
    public function testPrint()
    {
        $user = User::query()->find(80000);
        $warehouseEntry = factory(InboundOrder::class)->create([
            'user_id' => 80000,
        ]);
        $response = $this->signIn($user)->get(route('home.warehouse-entries.print', ['id' => $warehouseEntry->id]));
        $response->assertOk();

        $response = $this->signIn($user)->get(route('home.warehouse-entries.print', ['id' => 'asdasd']));
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('id 必须是个整数', $content['message']);

        $response = $this->signIn($user)->get(route('home.warehouse-entries.print', ['id' => '-2']));
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('id 的最小长度为 1 位', $content['message']);
    }

    public function testPrintWarehouseEntryWithNonExistentId()
    {
        $user = User::query()->find(80000);
        $nonExistentId = 999;
        $response = $this->signIn($user)->get(route('home.warehouse-entries.print', ['id' => $nonExistentId]));
        $response->assertStatus(422);
        $response->assertJson([
            'message' => '入库单已删除，无法打印',
            'code'    => 0
        ]);
    }
}
// @codingStandardsIgnoreEnd
