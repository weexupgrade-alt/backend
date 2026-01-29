<?php

namespace Http\Controllers\Traits;

use App\BackendTask;
use App\Commodity;
use App\InboundOrder;
use App\InboundOrderBox;
use App\InboundOrderBoxItem;
use App\Models\Async\ExportOrder;
use App\Services\Business\AsyncTask\ExcelReader\Service\ExcelReader;
use App\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Redis;
use Tests\old\TestCase;
use Tests\old\Traits\SignIn;
use Tests\old\Unit\Services\GeneralParameterValidationParamsTest;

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

    /**
     * @test
     * @group ExcelExport
     * @return void
     */
    public function testIndexExportExcelWithGetIds()
    {
        $user = User::query()->find(80000);
        $baseUrl = 'home.warehouse-entries.index';

        // 创建测试入库单数据
        $entry1 = factory(InboundOrder::class)->create([
            'warehouse_id' => 1,
            'user_id' => 80000,
        ]);
        $entry2 = factory(InboundOrder::class)->create([
            'warehouse_id' => 1,
            'user_id' => 80000,
        ]);

        // 测试 getIds = true 的情况
        $url = route($baseUrl, [
            'exportExcel' => 'true',
            'getIds' => true,
            'ids' => $entry1->id . ',' . $entry2->id,
        ]);
        $response = $this->signIn($user)->get($url);
        $response->assertStatus(200);

        $responseContent = $response->getContent();
        $this->assertNotEmpty($responseContent);
    }

    /**
     * @test
     * @group ExcelExport
     * @return void
     */
    public function testIndexExportExcelWithGetExportList()
    {
        $user = User::query()->find(80000);
        $baseUrl = 'home.warehouse-entries.index';

        // 创建测试数据
        $commodity1 = factory(Commodity::class)->create([
            'user_id' => 80000,
        ]);
        $entry1 = factory(InboundOrder::class)->create([
            'warehouse_id' => 1,
            'user_id' => 80000,
        ]);
        $box1 = factory(InboundOrderBox::class)->create([
            'entry_id' => $entry1->id,
        ]);
        factory(InboundOrderBoxItem::class)->create([
            'box_id' => $box1->id,
            'commodity_id' => $commodity1->id,
        ]);

        // 测试 getExportList = true 的情况
        $url = route($baseUrl, [
            'exportExcel' => 'true',
            'getExportList' => true,
            'ids' => $entry1->id,
        ]);
        $response = $this->signIn($user)->get($url);
        $response->assertStatus(200);

        $responseContent = $response->getContent();
        $responseArray = json_decode($responseContent, true);

        // 验证返回的数据结构
        $this->assertIsArray($responseArray);
        if (!empty($responseArray)) {
            // 检查是否包含入库单导出数据的结构
            $this->assertArrayHasKey('data', $responseArray);
        }

        $taskId = $responseArray['data']['id'];
        // 插入到确认出库单 ID 表
        $response = $this->withHeader('Authorization', 'Bearer ' . config('async_api.api_token'))
            ->post('/async-excel-writer-task-data', [
            'taskId' => $taskId,
            'exportExcel' => true,
            'ids' => $entry1->id,
            'identifying' => 'AsyncTask',
            'UserId' => 80000,
        ]);
        $response->assertStatus(200);
        // 检查数据是否正确
        $res = ExportOrder::query()->where('task_id', $taskId)
            ->first();
        $this->assertEquals($res->order_ids[0], $entry1->id);
        // 获取导出订单信息 - 成功
        $response = $this->withHeader('Authorization', 'Bearer ' . config('async_api.api_token'))
            ->get('/async-excel-writer-task-get-data?' . http_build_query([
                'taskId' => $taskId, 'exportExcel' => true,
                'identifying' => 'AsyncTask', 'getExportList' => true, 'UserId' => 80000
            ]));
        $this->assertEquals(200, $response->getStatusCode());
        $responseContent = $response->getContent();
        $responseArray = json_decode($responseContent, true);

        $this->assertEquals(1, count($responseArray['data']));
        $this->assertEquals('continue', $responseArray['state']);
        //获取导出订单信息 - 获取完成 应该返回 end
        $response = $this->withHeader('Authorization', 'Bearer ' . config('async_api.api_token'))
            ->get('/async-excel-writer-task-get-data?' . http_build_query([
                'taskId' => $taskId, 'exportExcel' => true,
                'identifying' => 'AsyncTask', 'getExportList' => true, 'UserId' => 80000
            ]));
        $this->assertEquals(200, $response->getStatusCode());
        $responseContent2 = $response->getContent();
        $responseArray2 = json_decode($responseContent2, true);
        $this->assertEquals('end', $responseArray2['state']);
    }

    /**
     * @test
     * @group ExcelExport
     * @return void
     */
    public function testIndexExportExcelWithIdsFilter()
    {
        $user = User::query()->find(80000);
        $baseUrl = 'home.warehouse-entries.index';

        // 创建测试数据
        $commodity1 = factory(Commodity::class)->create([
            'user_id' => 80000,
        ]);
        $entry1 = factory(InboundOrder::class)->create([
            'warehouse_id' => 1,
            'user_id' => 80000,
        ]);
        $box1 = factory(InboundOrderBox::class)->create([
            'entry_id' => $entry1->id,
        ]);
        factory(InboundOrderBoxItem::class)->create([
            'box_id' => $box1->id,
            'commodity_id' => $commodity1->id,
        ]);

        // 测试带 ids 参数的默认导出情况
        $url = route($baseUrl, [
            'exportExcel' => 'true',
            'ids' => $entry1->id,
        ]);
        $response = $this->signIn($user)->get($url);
        $response->assertStatus(200);

        $responseContent = $response->getContent();
        $responseArray = json_decode($responseContent, true);

        // 验证创建了后台任务
        $this->assertArrayHasKey('data', $responseArray);
        $this->assertArrayHasKey('id', $responseArray['data']);
        $this->assertArrayHasKey('taskName', $responseArray['data']);
        $this->assertArrayHasKey('res', $responseArray['data']);

        // 验证后台任务确实被创建
        $res = BackendTask::query()->where(['id' => $responseArray['data']['id']])->exists();
        $this->assertTrue($res);
    }

    /**
     * @test
     * @group ExcelExport
     * @return void
     */
    public function testIndexExportExcelDefaultBehavior()
    {
        $user = User::query()->find(80000);
        $baseUrl = 'home.warehouse-entries.index';

        // 创建测试数据
        $commodity1 = factory(Commodity::class)->create([
            'user_id' => 80000,
        ]);
        $entry1 = factory(InboundOrder::class)->create([
            'warehouse_id' => 1,
            'user_id' => 80000,
        ]);
        $box1 = factory(InboundOrderBox::class)->create([
            'entry_id' => $entry1->id,
        ]);
        factory(InboundOrderBoxItem::class)->create([
            'box_id' => $box1->id,
            'commodity_id' => $commodity1->id,
        ]);

        // 测试默认导出行为（不带 getIds 和 getExportList 参数）
        $url = route($baseUrl, [
            'exportExcel' => 'true',
        ]);
        $response = $this->signIn($user)->get($url);
        $response->assertStatus(200);

        $responseContent = $response->getContent();
        $responseArray = json_decode($responseContent, true);

        // 验证响应结构
        $this->assertArrayHasKey('data', $responseArray);
        $data = $responseArray['data'];

        $this->assertArrayHasKey('id', $data);
        $this->assertArrayHasKey('taskName', $data);
        $this->assertArrayHasKey('res', $data);

        // 验证后台任务被创建
        $taskExists = BackendTask::query()->where(['id' => $data['id']])->exists();
        $this->assertTrue($taskExists);
    }

    /**
     * @test
     * @group ExcelExport
     * @return void
     */
    public function testIndexExportExcelWithMultipleFilters()
    {
        $user = User::query()->find(80000);
        $baseUrl = 'home.warehouse-entries.index';

        // 创建测试数据
        $commodity1 = factory(Commodity::class)->create([
            'user_id' => 80000,
            'SKU' => 'TEST-SKU-2024',
        ]);
        $entry1 = factory(InboundOrder::class)->create([
            'warehouse_id' => 1,
            'user_id' => 80000,
            'entryId' => 'ENTRY-TEST-001',
        ]);
        $box1 = factory(InboundOrderBox::class)->create([
            'entry_id' => $entry1->id,
        ]);
        factory(InboundOrderBoxItem::class)->create([
            'box_id' => $box1->id,
            'commodity_id' => $commodity1->id,
        ]);

        // 测试多个过滤条件的导出
        $url = route($baseUrl, [
            'exportExcel' => 'true',
            'multiSkuOrBarCode' => 'TEST-SKU',
            'entryId' => 'ENTRY-TEST',
            'state' => 'draft',
        ]);
        $response = $this->signIn($user)->get($url);
        $response->assertStatus(200);

        $responseContent = $response->getContent();
        $responseArray = json_decode($responseContent, true);

        // 验证创建了后台任务
        $this->assertArrayHasKey('data', $responseArray);
        $this->assertArrayHasKey('id', $responseArray['data']);

        // 验证后台任务确实被创建
        $res = BackendTask::query()->where(['id' => $responseArray['data']['id']])->exists();
        $this->assertTrue($res);
    }

    /**
     * @test
     * @group ExcelExport
     * @return void
     */
    public function testIndexExportExcelWithDateRange()
    {
        $user = User::query()->find(80000);
        $baseUrl = 'home.warehouse-entries.index';

        // 创建测试数据
        $commodity1 = factory(Commodity::class)->create([
            'user_id' => 80000,
        ]);
        $entry1 = factory(InboundOrder::class)->create([
            'warehouse_id' => 1,
            'user_id' => 80000,
            'created_at' => now(),
        ]);
        $box1 = factory(InboundOrderBox::class)->create([
            'entry_id' => $entry1->id,
        ]);
        factory(InboundOrderBoxItem::class)->create([
            'box_id' => $box1->id,
            'commodity_id' => $commodity1->id,
        ]);

        // 测试带时间范围的导出
        $dateRange = now()->subDays(7)->format('Y-m-d') . ' - ' . now()->format('Y-m-d');
        $url = route($baseUrl, [
            'exportExcel' => 'true',
            'queryDateRange' => $dateRange,
        ]);
        $response = $this->signIn($user)->get($url);
        $response->assertStatus(200);

        $responseContent = $response->getContent();
        $responseArray = json_decode($responseContent, true);

        // 验证创建了后台任务
        $this->assertArrayHasKey('data', $responseArray);
        $this->assertArrayHasKey('id', $responseArray['data']);

        // 验证后台任务确实被创建
        $res = BackendTask::query()->where(['id' => $responseArray['data']['id']])->exists();
        $this->assertTrue($res);
    }

    /**
     * @test
     * @group ExcelExport
     * @return void
     */
    public function testIndexExportExcelWithWarehouseIdFilter()
    {
        $user = User::query()->find(80000);
        $baseUrl = 'home.warehouse-entries.index';

        // 创建测试数据
        $commodity1 = factory(Commodity::class)->create([
            'user_id' => 80000,
        ]);
        $entry1 = factory(InboundOrder::class)->create([
            'warehouse_id' => 1,
            'user_id' => 80000,
        ]);
        $box1 = factory(InboundOrderBox::class)->create([
            'entry_id' => $entry1->id,
        ]);
        factory(InboundOrderBoxItem::class)->create([
            'box_id' => $box1->id,
            'commodity_id' => $commodity1->id,
        ]);

        // 测试带仓库ID过滤的导出
        $url = route($baseUrl, [
            'exportExcel' => 'true',
            'warehouseId' => 1,
        ]);
        $response = $this->signIn($user)->get($url);
        $response->assertStatus(200);

        $responseContent = $response->getContent();
        $responseArray = json_decode($responseContent, true);

        // 验证创建了后台任务
        $this->assertArrayHasKey('data', $responseArray);
        $this->assertArrayHasKey('id', $responseArray['data']);

        // 验证后台任务确实被创建
        $res = BackendTask::query()->where(['id' => $responseArray['data']['id']])->exists();
        $this->assertTrue($res);
    }

    /**
     * 测试异步导入中的订单（表字段为导入中），测试我查询出库单列表
     * 预期：查不到这条记录被过滤了
     *
     * @group async-import-ing
     */
    public function testGetListAsyncImporting()
    {
        $user = User::query()->find(80000);

        // 保证 redis 缓存是干净的
        Redis::del(InboundOrder::IMPORT_ING_ID_LIST_REDIS_KEY);
        $baseUrl = 'home.warehouse-entries.index';

        // 创建一个入库单
        $inboundOrder = factory(InboundOrder::class)->create( [
            'warehouse_id' => 1,
            'user_id' => $user->id
        ]);
        // 这个时候查询是应该有这一条记录的
        $response = $this->signIn($user)->get(
            route($baseUrl, [
                'entryId' => $inboundOrder->entryId,
            ])
        );
        $response->assertStatus(200)
            ->assertJson([
                'data' => [
                    'total' => 1,
                ],
            ]);

        // 设置出库单的导入状态为导入中
        $inboundOrder->import_status = ExcelReader::$importStatusIng;
        $inboundOrder->save();

        // 查询入库单应该是不存在该条记录的
        $response = $this->signIn($user)->get(
            route($baseUrl, [
                'entryId' => $inboundOrder->entryId,
            ])
        );
        $response->assertStatus(200)
            ->assertJson([
                'data' => [
                    'total' => 0,
                ],
            ]);
    }

    /**
     * 测试异步导入中的订单（RedisKEY List 存在这个出库单 ID），测试我查询出库单列表
     * 预期：查不到这条记录被过滤了
     *
     * @group async-import-ing
     */
    public function testGetListAsyncImportingRedis()
    {
        $user = User::query()->find(80000);

        Redis::del(InboundOrder::IMPORT_ING_ID_LIST_REDIS_KEY);

        $baseUrl = 'home.warehouse-entries.index';

        // 创建一个入库单
        $inboundOrder = factory(InboundOrder::class)->create(
            [
                'warehouse_id' => 1,
                'user_id' => $user->id
            ]
        );
        // 这个时候查询是应该有这一条记录的
        $response = $this->signIn($user)->get(
            route($baseUrl, [
                'entryId' => $inboundOrder->entryId,
            ])
        );

        $response->assertStatus(200)
            ->assertJson([
                'data' => [
                    'total' => 1,
                ],
            ]);

        // 加上导入中 缓存的 ids 集合
        $redis = Redis::connection();
        $redis->lpush($inboundOrder::IMPORT_ING_ID_LIST_REDIS_KEY, $inboundOrder->id);

        // 获取列表应该不存在该条记录的
        $response = $this->signIn($user)->get(
            route($baseUrl, [
                'entryId' => $inboundOrder->entryId,
            ])
        );
        $response->assertStatus(200)
            ->assertJson([
                'data' => [
                    'total' => 0,
                ],
            ]);

        // 移除缓存 应该是 1
        $redis->lrem($inboundOrder::IMPORT_ING_ID_LIST_REDIS_KEY, 0, $inboundOrder->id);

        // 获取列表应该不存在该条记录的
        $response = $this->signIn($user)->get(
            route($baseUrl, [
                'entryId' => $inboundOrder->entryId,
            ])
        );

        $response->assertStatus(200)
            ->assertJson([
                'data' => [
                    'total' => 1,
                ],
            ]);
    }
}
// @codingStandardsIgnoreEnd
