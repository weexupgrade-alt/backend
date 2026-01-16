<?php

namespace Http\Controllers\Traits;

use App\BackendTask;
use App\Commodity;
use App\InboundOrder;
use App\InboundOrderBox;
use App\InboundOrderBoxItem;
use App\InboundOrderStocktake;
use App\InboundOrderStocktakeItem;
use App\Models\Async\ExportOrder;
use App\OutboundOrder;
use App\Services\Business\AsyncTask\ExcelReader\Service\ExcelReader;
use App\WarehouseStorage;
use App\WarehouseStorageBoxCommodity;
use Illuminate\Support\Facades\Redis;
use Tests\old\Unit\Services\GeneralParameterValidationParamsTest;
use Tests\old\Unit\UnitTestCase;

// @codingStandardsIgnoreStart
class AdminWarehouseEntriesControllerTest extends UnitTestCase
{
    /**
     * @test
     * @group api-params-validate-query
     * @group api-params-validate-query-2
     * @return void
     */
    public function testSearch()
    {
        $this->adminSignIn();

        $baseUrl = 'admin.warehouse-entries.search';
        $order = factory(InboundOrder::class)->create([
            'warehouse_id' => 1,
        ]);

        $url = route($baseUrl, [
           'id' => $order->entryId,
        ]);
        $response = $this->get($url);
        $response->assertStatus(422);
    }

    /**
     * @test
     * @group api-params-validate-query
     * @group api-params-validate-query-2
     * @return void
     */
    public function testShow(): void
    {
        $this->adminSignIn();
        $baseUrl = 'admin.warehouse-entries.show';

        $order = factory(InboundOrder::class)->create([
            'warehouse_id' => 1,
        ]);

        $response = $this->get(route($baseUrl, ['warehouse_entry' => 'asd']));
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('id 必须是个整数', $content['message']);

        $response = $this->get(route($baseUrl, ['warehouse_entry' => '-1']));
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('id 的最小长度为 1 位', $content['message']);

        $response = $this->get(route($baseUrl, ['warehouse_entry' => $order->id]));
        $response->assertStatus(200);
    }
    /**
     * @test export
     * @group api-params-validate-query
     * @group api-params-validate-query-23
     * @return void
     */
    public function testShowExport(): void
    {
        $this->adminSignIn();
        $baseUrl = 'admin.warehouse-entries.show';

        $order = factory(InboundOrder::class)->create([
            'warehouse_id' => 1,
        ]);

        $response = $this->get(route($baseUrl, ['warehouse_entry' => 'asd']));
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('id 必须是个整数', $content['message']);

        $response = $this->get(route($baseUrl, ['warehouse_entry' => '-1']));
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('id 的最小长度为 1 位', $content['message']);

        $response = $this->get(route($baseUrl, ['warehouse_entry' => $order->id, 'exportExcel' => 'true']));
        $response->assertStatus(200);
        $responseContent = $response->getContent();
        $responseArray = json_decode($responseContent, true);
        $res = BackendTask::query()->where(['id' => $responseArray['data']['id']])->exists();
        $this->assertTrue($res);
    }

    /**
     * @test
     * @group api-params-validate-query
     * @group api-params-validate-query-2
     * @return void
     */
    public function testIndex(): void
    {
        $this->adminSignIn();
        $baseUrl = 'admin.warehouse-entries.index';
        $response = $this->get(route($baseUrl));
        $response->assertOk();

        $response = $this->get(route($baseUrl, [
            'exportExcel' => 'asd',
        ]));
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('选定的 export excel 是无效的', $content['message']);

        $response = $this->get(route($baseUrl, [
            'isOfficialShipper' => 'asd',
        ]));
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('选定的 is official shipper 是无效的', $content['message']);

        // 验证一下时间范围
        foreach (GeneralParameterValidationParamsTest::validateRangeDateErrorCondition() as $key => $message) {
            $resposne = $this->get(route($baseUrl, [
                'queryDateRange' => $key
            ]));
            $resposne->assertStatus(400);
            $content = json_decode($resposne->content(), true);
            $this->assertEquals($message, $content['message']);
        }

        $resposne = $this->get(route($baseUrl, [
            'queryDateRange' => GeneralParameterValidationParamsTest::validateRangeDateSuccessCondition()
        ]));
        $resposne->assertOk();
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
            'entryId' => $this->faker->word(),
        ]);
        $entry2 = factory(InboundOrder::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
            'entryId' => $this->faker->word(),
        ]);
        $box1 = factory(InboundOrderBox::class)->create([
            'entry_id' => $entry->id,
        ]);
        $box2 = factory(InboundOrderBox::class)->create([
            'entry_id' => $entry2->id,
        ]);
        $item1 = factory(InboundOrderBoxItem::class)->create([
            'commodity_id' => $commodity->id,
            'box_id' => $box1->id,
            'real_count' => 100,
            'unqualified_count' => 200,
        ]);
        $item2 = factory(InboundOrderBoxItem::class)->create([
            'commodity_id' => $commodity2->id,
            'box_id' => $box2->id,
            'real_count' => 100,
            'unqualified_count' => 200,
        ]);
        // 根据 SKU 查询
        $response = $this->adminSignIn()->json(
            'GET',
            route('admin.warehouse-entries.index'),
            [
                'multiSkuOrBarCode' => $commodity->SKU,
            ]
        );
        $response->assertStatus(200);
        $response->assertSee($entry->id);
    }

    /**
     * @test
     * @group api-params-validate-query
     * @group api-params-validate-query-2
     * @return void
     */
    public function testPrint(): void
    {
        $this->adminSignIn();

        $baseUrl = 'admin.warehouse-entries.print';
        $warehouseEntry = factory(InboundOrder::class)->create([
            'user_id' => 80000,
        ]);
        $response = $this->get(route($baseUrl, ['id' => $warehouseEntry->id]));
        $response->assertOk();

        $response = $this->get(route($baseUrl, ['id' => 'asdasd']));
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('id 必须是个整数', $content['message']);

        $response = $this->get(route($baseUrl, ['id' => '-2']));
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('id 的最小长度为 1 位', $content['message']);
    }

     /**
     * @test
     * @group api-params-validate-query
     * @group api-params-validate-query-2
     * @return void
     */
    public function testShowDeleted(): void
    {
        $this->adminSignIn();
        $baseUrl = 'admin.warehouse-entries.show';

        $order = factory(InboundOrder::class)->create([
            'warehouse_id' => 1,
        ]);

        $order->delete();

        $response = $this->get(route($baseUrl, ['warehouse_entry' => $order->id]));
        $response->assertStatus(200);
    }

    public function testCanPrintWarehouseEntry()
    {
        $this->adminSignIn();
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

        $response = $this->get(route('admin.warehouse-entries.print', ['id' => $warehouseEntry->id]));

        $response
            ->assertStatus(200)
            ->assertJsonStructure([
                'data' => [
                    'warehouseEntry' => [
                        'id',
                        'entryId',
                        'entryId_dns1d',
                        'boxes' => [
                            '*' => [
                                'id',
                                'items' => [
                                    '*' => [
                                        'id',
                                        'imageUrl',
                                        'SKU',
                                        'commodity' => [
                                            'id',
                                            'SKU',
                                            'image',
                                        ]
                                    ]
                                ]
                            ]
                        ]
                    ]
                ],
                'meta',
                'message',
                'code'
            ]);
    }

    public function testCannotPrintNonExistentWarehouseEntry()
    {
        $this->adminSignIn();
        $response = $this->get(route('admin.warehouse-entries.print', ['id' => 9999]));

        $response
            ->assertStatus(422)
            ->assertJson(['message' => '入库单已删除，无法打印']);
    }

    /**
     * @test
     * @group api-params-validate-query
     * @group api-params-validate-query-23
     * @return void
     */
    public function testIndexExportExcelWithGetIds()
    {
        $this->adminSignIn();
        $baseUrl = 'admin.warehouse-entries.index';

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
        $response = $this->get($url);
        $response->assertStatus(200);

        // 返回应该是查询构建器，这里我们验证响应结构
        $responseContent = $response->getContent();
        $this->assertNotEmpty($responseContent);
    }

    /**
     * @test
     * @group api-params-validate-query
     * @group api-params-validate-query-23
     * @return void
     */
    public function testIndexExportExcelWithGetExportList()
    {
        $this->adminSignIn();
        $baseUrl = 'admin.warehouse-entries.index';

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
        $response = $this->get($url);
        $response->assertStatus(200);

        $responseContent = $response->getContent();
        $responseArray = json_decode($responseContent, true);

        // 验证返回的数据结构
        $this->assertIsArray($responseArray);
        if (!empty($responseArray)) {
            // 检查是否包含入库单导出数据的结构
            $this->assertArrayHasKey('data', $responseArray);
        }
    }

    /**
     * @test
     * @group api-params-validate-query
     * @group api-params-validate-query-23
     * @return void
     */
    public function testIndexExportExcelWithIdsFilter()
    {
        $this->adminSignIn();
        $baseUrl = 'admin.warehouse-entries.index';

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
        $response = $this->get($url);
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
     * @group api-params-validate-query
     * @group api-params-validate-query-23
     * @return void
     */
    public function testIndexExportExcelDefaultBehavior()
    {
        $this->adminSignIn();
        $baseUrl = 'admin.warehouse-entries.index';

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
            'userId' => 80000,
        ]);
        $response = $this->get($url);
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
     * @group api-params-validate-query
     * @group api-params-validate-query-23
     * @return void
     */
    public function testIndexExportExcelWithMultipleFilters()
    {
        $this->adminSignIn();
        $baseUrl = 'admin.warehouse-entries.index';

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
            'userId' => 80000,
            'multiSkuOrBarCode' => 'TEST-SKU',
            'entryId' => 'ENTRY-TEST',
        ]);
        $response = $this->get($url);
        $response->assertStatus(200);

        $responseContent = $response->getContent();
        $responseArray = json_decode($responseContent, true);

        // 验证创建了后台任务
        $this->assertArrayHasKey('data', $responseArray);
        $this->assertArrayHasKey('id', $responseArray['data']);

        // 验证后台任务确实被创建
        $res = BackendTask::query()->where(['id' => $responseArray['data']['id']])->exists();
        $this->assertTrue($res);

        $taskId = $responseArray['data']['id'];
        // 插入到确认出库单 ID 表
        $response = $this->withHeader('Authorization', 'Bearer ' . config('async_api.api_token'))
            ->post('/async-excel-writer-task-data', [
            'taskId' => $taskId,
            'exportExcel' => true,
            'ids' => $entry1->id,
            'identifying' => 'AsyncTask',
            'AdminUserId' => 1,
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
                'identifying' => 'AsyncTask', 'getExportList' => true, 'AdminUserId' => 1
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
                'identifying' => 'AsyncTask', 'getExportList' => true, 'AdminUserId' => 1
            ]));
        $this->assertEquals(200, $response->getStatusCode());
        $responseContent2 = $response->getContent();
        $responseArray2 = json_decode($responseContent2, true);
        $this->assertEquals('end', $responseArray2['state']);
    }

    /**
     * @test
     * @group api-params-validate-query
     * @group api-params-validate-query-23
     * @return void
     */
    public function testIndexExportExcelWithDateRange()
    {
        $this->adminSignIn();
        $baseUrl = 'admin.warehouse-entries.index';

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
            'userId' => 80000,
            'queryDateRange' => $dateRange,
        ]);
        $response = $this->get($url);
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
     * 测试一下pda 上架
     */
    public function testBasePdaPutAway()
    {
        $url = 'admin.warehouse-entries.pda-put-away';
        // 先整理一些清点数据
        // 创建一个产品数据
        /** @var Commodity $commodity */
        $commodity = factory(Commodity::class)->create([
            'user_id' => 80000,
        ]);
        $inboundOrder = factory(InboundOrder::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
        ]);

        // 先整理一些头程清点数据
        /** @var InboundOrderStocktake $stockTake */
        $stockTake = factory(InboundOrderStocktake::class)->create([
            'status' => InboundOrderStocktake::STATUS_PRINTED,
            'source_id' => $inboundOrder->id,
            'source' => InboundOrderStocktake::SOURCE_TYPE_BULK_ENTRIES_NON_TRANSPORT,
            'created_at' => now()
        ]);
        $stockTake->status = InboundOrderStocktake::STATUS_PRINTED;
        $stockTake->save();

        $item1 = factory(InboundOrderStocktakeItem::class)->create([
            'commodity_id' => $commodity->id,
            'count' => 5,
            'put_item_count' => 0,
            'stocktake_id' => $stockTake->id,
        ]);
        $item2 = factory(InboundOrderStocktakeItem::class)->create([
            'commodity_id' => $commodity->id,
            'count' => 10,
            'put_item_count' => 0,
            'stocktake_id' => $stockTake->id,
        ]);

        $storage = factory(WarehouseStorage::class)->create([
            'storage_area' => 'stack',
            'warehouse_id' => 1,
            'commodity_id' => null,
            'user_id' => null,
        ]);
        // 先上架5个试下
        $requestData = [
            'id' => $inboundOrder->id,
            'nowQueryTime' => now()->addDays(20)->timestamp,
            'shelves_data' => [
                [
                    "commodity_id" => $commodity->id,
                    "SKU" => $commodity->SKU,
                    "storage_area" => $storage->storage_area,
                    "container_id" => $storage->container_id,
                    "count" => 5,
                    "maxcount" => 15
                ]
            ]
        ];

        $response = $this->adminSignIn()->post(route($url), $requestData);
        $response->assertOk();

        // 验证下数据
        $stockTake->refresh();
        // 这时候还没有全部上架， 所以清点单的状态应该仍然是打印状态
        $this->assertEquals(InboundOrderStocktake::STATUS_PRINTED, $stockTake->status);
        // 查看下清点详情, 请点详情已上架数量应该增加了。
        $item1->refresh();
        $this->assertEquals(5, $item1->put_item_count);

        // 看下储位情况
        $storage->refresh();
        $this->assertEquals(15, $storage->maxcount);
        $this->assertEquals($commodity->id, $storage->commodity_id);
        $this->assertEquals(5, $storage->total_mounted_count);

        // 看下批次
        $batch = WarehouseStorageBoxCommodity::query()
            ->where('container_id', $storage->container_id)
            ->where('storage_area', $storage->storage_area)
            ->where('warehouse_id', $storage->warehouse_id)
            ->first();

        $this->assertEquals(5, $batch->count);
        $this->assertEquals(5, $batch->mounted_count);

        // 接下来再上架7个
        $requestData = [
            'id' => $inboundOrder->id,
            'nowQueryTime' => now()->addDays(20)->timestamp,
            'shelves_data' => [
                [
                    "commodity_id" => $commodity->id,
                    "SKU" => $commodity->SKU,
                    "storage_area" => $storage->storage_area,
                    "container_id" => $storage->container_id,
                    "count" => 7,
                    "maxcount" => 15
                ]
            ]
        ];

        $response = $this->adminSignIn()->post(route($url), $requestData);
        $response->assertOk();

        // 验证下数据
        $stockTake->refresh();
        // 这时候还没有全部上架， 所以清点单的状态应该仍然是打印状态
        $this->assertEquals(InboundOrderStocktake::STATUS_PRINTED, $stockTake->status);
        // 查看下清点详情, 请点详情已上架数量应该增加了。
        $item2->refresh();
        $this->assertEquals(7, $item2->put_item_count);

        // 看下储位情况
        $storage->refresh();
        $this->assertEquals(15, $storage->maxcount);
        $this->assertEquals($commodity->id, $storage->commodity_id);
        $this->assertEquals(12, $storage->total_mounted_count);

        // 看下批次
        $batch = WarehouseStorageBoxCommodity::query()
            ->where('container_id', $storage->container_id)
            ->where('storage_area', $storage->storage_area)
            ->where('warehouse_id', $storage->warehouse_id)
            ->latest('id')
            ->first();

        $this->assertEquals(7, $batch->count);
        $this->assertEquals(7, $batch->mounted_count);

        // 到这里，去拿去一下推荐储位，看下是否还剩3个需要上架
        $response = $this->adminSignIn()->get(route('admin.warehouse-storage.get-stock-barcode-recommend', [
            'entryId' => $inboundOrder->entryId,
            'barCode' => $commodity->barCode,
            'warehouseId' => 1,
        ]));
        $response->assertOk();
        $content = $response->json();
        $this->assertEquals(3, $content['data']['commodityCount']);

        // 给剩下的3个上架了
        $requestData = [
            'id' => $inboundOrder->id,
            'nowQueryTime' => now()->addDays(20)->timestamp,
            'shelves_data' => [
                [
                    "commodity_id" => $commodity->id,
                    "SKU" => $commodity->SKU,
                    "storage_area" => $storage->storage_area,
                    "container_id" => $storage->container_id,
                    "count" => 3,
                    "maxcount" => 15
                ]
            ]
        ];

        $response = $this->adminSignIn()->post(route($url), $requestData);
        $response->assertOk();

        // 验证下数据
        $stockTake->refresh();
        // 这时候还没有全部上架， 所以清点单的状态应该仍然是打印状态
        $this->assertEquals(InboundOrderStocktake::STATUS_FINISHED, $stockTake->status);
        // 查看下清点详情, 请点详情已上架数量应该增加了。
        $item2->refresh();
        $this->assertEquals(10, $item2->put_item_count);

        // 看下储位情况
        $storage->refresh();
        $this->assertEquals(15, $storage->maxcount);
        $this->assertEquals($commodity->id, $storage->commodity_id);
        $this->assertEquals(15, $storage->total_mounted_count);

        // 看下批次
        $batch = WarehouseStorageBoxCommodity::query()
            ->where('container_id', $storage->container_id)
            ->where('storage_area', $storage->storage_area)
            ->where('warehouse_id', $storage->warehouse_id)
            ->latest('id')
            ->first();

        $this->assertEquals(3, $batch->count);
        $this->assertEquals(3, $batch->mounted_count);
    }

    public function testBasePdaPutAwayAllPutAway()
    {
        $url = 'admin.warehouse-entries.pda-put-away';
        // 先整理一些清点数据
        // 创建一个产品数据
        /** @var Commodity $commodity */
        $commodity = factory(Commodity::class)->create([
            'user_id' => 80000,
        ]);
        $inboundOrder = factory(InboundOrder::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
        ]);

        // 先整理一些头程清点数据
        /** @var InboundOrderStocktake $stockTake */
        $stockTake = factory(InboundOrderStocktake::class)->create([
            'status' => InboundOrderStocktake::STATUS_PRINTED,
            'source_id' => $inboundOrder->id,
            'source' => InboundOrderStocktake::SOURCE_TYPE_BULK_ENTRIES_NON_TRANSPORT,
            'created_at' => now()
        ]);
        $stockTake->status = InboundOrderStocktake::STATUS_PRINTED;
        $stockTake->save();

        $item1 = factory(InboundOrderStocktakeItem::class)->create([
            'commodity_id' => $commodity->id,
            'count' => 5,
            'put_item_count' => 0,
            'stocktake_id' => $stockTake->id,
        ]);
        $item2 = factory(InboundOrderStocktakeItem::class)->create([
            'commodity_id' => $commodity->id,
            'count' => 10,
            'put_item_count' => 0,
            'stocktake_id' => $stockTake->id,
        ]);

        $storage = factory(WarehouseStorage::class)->create([
            'storage_area' => 'stack',
            'warehouse_id' => 1,
            'commodity_id' => null,
            'user_id' => null,
        ]);
        // 先上架5个试下
        $requestData = [
            'id' => $inboundOrder->id,
            'nowQueryTime' => now()->addDays(20)->timestamp,
            'shelves_data' => [
                [
                    "commodity_id" => $commodity->id,
                    "SKU" => $commodity->SKU,
                    "storage_area" => $storage->storage_area,
                    "container_id" => $storage->container_id,
                    "count" => 15,
                    "maxcount" => 15
                ]
            ]
        ];

        $response = $this->adminSignIn()->post(route($url), $requestData);
        $response->assertOk();

        // 验证下数据
        $stockTake->refresh();
        // 这时候还没有全部上架， 所以清点单的状态应该仍然是打印状态
        $this->assertEquals(InboundOrderStocktake::STATUS_FINISHED, $stockTake->status);
        // 查看下清点详情, 请点详情已上架数量应该增加了。
        $item1->refresh();
        $this->assertEquals(5, $item1->put_item_count);
        $item2->refresh();
        $this->assertEquals(10, $item2->put_item_count);

        // 看下储位情况
        $storage->refresh();
        $this->assertEquals(15, $storage->maxcount);
        $this->assertEquals($commodity->id, $storage->commodity_id);
        $this->assertEquals(15, $storage->total_mounted_count);

        // 看下批次
        $batch = WarehouseStorageBoxCommodity::query()
            ->where('container_id', $storage->container_id)
            ->where('storage_area', $storage->storage_area)
            ->where('warehouse_id', $storage->warehouse_id)
            ->count();

        $this->assertEquals(2, $batch);

    }

    /**
     * 测试异步导入中的订单（表字段为导入中），测试我查询出库单列表
     * 预期：查不到这条记录被过滤了
     *
     * @group async-import-ing
     */
    public function testGetListAsyncImporting()
    {
        // 保证 redis 缓存是干净的
        Redis::del(InboundOrder::IMPORT_ING_ID_LIST_REDIS_KEY);
        $baseUrl = 'admin.warehouse-entries.index';

        // 创建一个入库单
        $inboundOrder = factory(InboundOrder::class)->create( [
            'warehouse_id' => 1,
        ]);
        // 这个时候查询是应该有这一条记录的
        $response = $this->adminSignIn()->get(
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
        $response = $this->adminSignIn()->get(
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
        Redis::del(InboundOrder::IMPORT_ING_ID_LIST_REDIS_KEY);

        $baseUrl = 'admin.warehouse-entries.index';

        // 创建一个入库单
        $inboundOrder = factory(InboundOrder::class)->create(
            [
                'warehouse_id' => 1,
            ]
        );
        // 这个时候查询是应该有这一条记录的
        $response = $this->adminSignIn()->get(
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
        $response = $this->adminSignIn()->get(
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
        $response = $this->adminSignIn()->get(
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
