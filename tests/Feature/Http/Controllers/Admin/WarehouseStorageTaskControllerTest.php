<?php

namespace Tests\Feature\Http\Controllers\Admin;

use App\Commodity;
use App\Models\WarehouseStorageTask;
use Carbon\Carbon;
use App\Warehouse;
use App\WarehouseStorage;
use App\WarehouseStorageBox;
use App\WarehouseStorageBoxCommodity;
use App\Models\WarehouseStorageCommodityBacklog;
use Tests\old\Unit\Services\GeneralParameterValidationParamsTest;
use Tests\FeatureTestCase;

class WarehouseStorageTaskControllerTest extends FeatureTestCase
{
    public function testIndexWhenNoFilterLimited3Months(): void
    {
        $recentTask = factory(WarehouseStorageTask::class)->create([
            'created_at' => now()->subWeek(),
            'updated_at' => now()->subWeek(),
            'warehouse_id' => 1,
        ]);
        $oldTask = factory(WarehouseStorageTask::class)->create([
            'created_at' => now()->subMonths(4),
            'updated_at' => now()->subMonths(4),
            'warehouse_id' => 1,
        ]);

        $response = $this->adminSignIn()
            ->get(route('admin.storage-task.list', [
                'warehouseId' => 1,
            ]));

        $response->assertOk();
        $ids = collect($response->json('data.data'))
            ->pluck('id')
            ->map(fn($id) => (string) $id)
            ->all();
        $this->assertContains((string) $recentTask->id, $ids);
        $this->assertNotContains((string) $oldTask->id, $ids);
    }

    public function testIndexWhenBarCodeFilterNotLimited3Months(): void
    {
        $commodity = factory(Commodity::class)->create([
            'barCode' => 'STORAGE-BARCODE-1',
        ]);
        $oldTask = factory(WarehouseStorageTask::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'created_at' => now()->subMonths(4),
            'updated_at' => now()->subMonths(4),
        ]);

        $response = $this->adminSignIn()
            ->get(route('admin.storage-task.list', [
                'warehouseId' => 1,
                'barCode' => $commodity->barCode,
            ]));

        $response->assertOk();
        $ids = collect($response->json('data.data'))
            ->pluck('id')
            ->map(fn($id) => (string) $id)
            ->all();
        $this->assertContains((string) $oldTask->id, $ids);
    }

    public function testCancelWithValidate()
    {
        $url = 'admin.storage-task.cancel';
        $response = $this->adminSignIn()->post(route($url, [
            'id' => 'asd'
        ]));
        $response->assertStatus(400);
        $this->assertEquals('id 必须是个整数', $response->json('message'));

        $response = $this->adminSignIn()->post(route($url, [
            'id' => -1
        ]));
        $response->assertStatus(400);
        $this->assertEquals('id 的最小长度为 1 位', $response->json('message'));

        $task = factory(WarehouseStorageTask::class)->create();
        $response = $this->adminSignIn()->post(route($url, [
            'id' => $task->id
        ]));
        $response->assertStatus(200);
    }

    /**
     * @test
     * @group unit-http-admin-warehouse-storage-task-controller-commodity-transfer-max-count-test
     * @group zpc-test-temp
     * @return void
     */
    public function testfinishCommodityWhenCommodityTransferMaxCount(): void
    {
        $this->adminSignIn();
        // 整理数据，在商品转移的时候，如果需要转移的商品，大于目标储位数量，那么进行报错
        // 商品
        $commodity = factory(Commodity::class)->create([
            'user_id' => 80000,
        ]);
        // 来源储位
        $formStorage = factory(WarehouseStorage::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'storage_area' => Warehouse::AREA_RACK,
            'maxcount' => 10,
        ]);
        $box = factory(WarehouseStorageBox::class)->create([
            'container_id' => $formStorage->id,
        ]);
        // 目标储位已有10个库存了
        factory(WarehouseStorageBoxCommodity::class)->create([
            'container_id' => $formStorage->container_id,
            'count' => 10,
            'mounted_count' => 10,
            'commodity_id' => $commodity->id,
            'storage_area' => Warehouse::AREA_RACK,
            'user_id' => 80000,
            'warehouse_id' => 1,
            'box_id' => $box->id,
        ]);

        // 目标储位
        $targetStorage = factory(WarehouseStorage::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'storage_area' => Warehouse::AREA_RACK,
            'maxcount' => 10,
        ]);
        $box = factory(WarehouseStorageBox::class)->create([
            'container_id' => $targetStorage->id,
        ]);
        // 目标储位已有5个库存了
        factory(WarehouseStorageBoxCommodity::class)->create([
            'container_id' => $targetStorage->container_id,
            'count' => 5,
            'mounted_count' => 5,
            'commodity_id' => $commodity->id,
            'storage_area' => Warehouse::AREA_RACK,
            'user_id' => 80000,
            'warehouse_id' => 1,
            'box_id' => $box->id,
        ]);

        $this->assertEquals(5, $targetStorage->getTotalMountedCountAttribute());
        $this->assertEquals(10, $formStorage->getTotalMountedCountAttribute());
        // 创建一个商品转移任务，往目标储位转移 超过 5个的商品
        $task = factory(WarehouseStorageTask::class)->create([
            'count' => 6,
            'commodity_id' => $commodity->id,
            'source_type' => 'commodity_transfer',
            'warehouse_id' => 1,
        ]);

        $recommendContainers = WarehouseStorage::getCommodityTransferContainer($commodity->id, 1, Warehouse::AREA_RACK, $formStorage, 'commodity_transfer');
        /** @var WarehouseStorageTask task*/
        $task = WarehouseStorageTask::commodityTransferGenerate($commodity->id, 1, $recommendContainers, $formStorage, 'commodity_transfer', 6);
        $task['exist'] = false;

        // 开始进行转移
        try {
            $task->finishCommodityTransfer($targetStorage, Warehouse::AREA_RACK);
        } catch (\Throwable $e) {
            $this->assertEquals("目标储位: {$targetStorage->container_id} 当前容量已超最大容量", $e->getMessage());
        }
    }

    public function testCreateCommodityTransferWithValidate()
    {
        $url = 'admin.storage-task.commodity-transfer-create';
        $response = $this->adminSignIn()->post(route($url));
        $response->assertStatus(400);
        $this->assertEquals('commodity id 字段必须填写', $response->json('message'));

        $response = $this->adminSignIn()->post(route($url, [
            'commodity_id' => 'asd'
        ]));
        $response->assertStatus(400);
        $this->assertEquals('commodity id 必须是个整数', $response->json('message'));

        $response = $this->adminSignIn()->post(route($url, [
            'commodity_id' => -1
        ]));
        $response->assertStatus(400);
        $this->assertEquals('commodity id 的最小长度为 1 位', $response->json('message'));

        $response = $this->adminSignIn()->post(route($url, [
            'commodity_id' => 1,
        ]));
        $response->assertStatus(400);
        $this->assertEquals('storage area 字段必须填写', $response->json('message'));

        $response = $this->adminSignIn()->post(route($url, [
            'commodity_id' => 1,
            'storage_area' => 'asd'
        ]));
        $response->assertStatus(400);
        $this->assertEquals('选定的 storage area 是无效的', $response->json('message'));

        $response = $this->adminSignIn()->post(route($url, [
            'commodity_id' => 1,
            'storage_area' => Warehouse::AREA_RACK,
        ]));
        $response->assertStatus(400);
        $this->assertEquals('container id 字段必须填写', $response->json('message'));

        $response = $this->adminSignIn()->post(route($url, [
            'commodity_id' => 1,
            'storage_area' => Warehouse::AREA_RACK,
            'container_id' => 'asd'
        ]));
        $response->assertStatus(400);
        $this->assertEquals('source type 字段必须填写', $response->json('message'));

        $response = $this->adminSignIn()->post(route($url, [
            'commodity_id' => 1,
            'storage_area' => Warehouse::AREA_RACK,
            'container_id' => 'asd',
            'source_type' => 'asd',
            'count' => 'asd'
        ]));
        $response->assertStatus(400);
        $this->assertEquals('count 必须是个整数', $response->json('message'));

        $response = $this->adminSignIn()->post(route($url, [
            'commodity_id' => 1,
            'storage_area' => Warehouse::AREA_RACK,
            'container_id' => 'asd',
            'source_type' => 'asd',
            'warehouse_id' => 'asd'
        ]));
        $response->assertStatus(400);
        $this->assertEquals('warehouse id 必须是个整数', $response->json('message'));

        $response = $this->adminSignIn()->post(route($url, [
            'commodity_id' => 1,
            'storage_area' => Warehouse::AREA_RACK,
            'container_id' => 'asd',
            'source_type' => 'asd',
            'warehouse_id' => -1,
        ]));
        $response->assertStatus(400);
        $this->assertEquals('warehouse id 的最小长度为 1 位', $response->json('message'));

        $commodity = factory(Commodity::class)->create();
        $response = $this->adminSignIn()->post(route($url, [
            'commodity_id' => $commodity->id,
            'storage_area' => Warehouse::AREA_RACK,
            'container_id' => 'asd',
            'source_type' => WarehouseStorageTask::SOURCE_BULK_COMMODITY_CROSS_AREA_TRANSFER,
        ]));
        $response->assertStatus(422);
        $this->assertEquals('跨区域转移需要填写数量', $response->json('message'));
    }

    public function testCreateScatterdDeduceWithValidate()
    {
        $url = 'admin.storage-task.create-scatterd-deduce';

        $response = $this->adminSignIn()->post(route($url));
        $response->assertStatus(400);
        $this->assertEquals('commodity id 字段必须填写', $response->json('message'));

        $response = $this->adminSignIn()->post(route($url, [
            'commodity_id' => 'asd'
        ]));
        $response->assertStatus(400);
        $this->assertEquals('commodity id 必须是个整数', $response->json('message'));

        $response = $this->adminSignIn()->post(route($url, [
            'commodity_id' => -1
        ]));
        $response->assertStatus(400);
        $this->assertEquals('commodity id 的最小长度为 1 位', $response->json('message'));

        $response = $this->adminSignIn()->post(route($url, [
            'commodity_id' => 1,
        ]));
        $response->assertStatus(400);
        $this->assertEquals('count 字段必须填写', $response->json('message'));

        $response = $this->adminSignIn()->post(route($url, [
            'commodity_id' => 1,
            'count' => 'asd'
        ]));
        $response->assertStatus(400);
        $this->assertEquals('count 必须是个整数', $response->json('message'));

        $response = $this->adminSignIn()->post(route($url, [
            'commodity_id' => 1,
            'count' => 1,
            'warehouse_id' => 'asd'
        ]));
        $response->assertStatus(400);
        $this->assertEquals('warehouse id 必须是个整数', $response->json('message'));

        $response = $this->adminSignIn()->post(route($url, [
            'commodity_id' => 1,
            'count' => 1,
            'warehouse_id' => -1
        ]));
        $response->assertStatus(400);
        $this->assertEquals('warehouse id 的最小长度为 1 位', $response->json('message'));

        $commodity = factory(Commodity::class)->create();
        $response = $this->adminSignIn()->post(route($url, [
            'commodity_id' => $commodity->id,
            'count' => 1,
        ]));
        $response->assertStatus(422);
        $this->assertEquals("商品：{$commodity->barCode} 可用库存不足（0）", $response->json('message'));
    }

    // 测试一下指定批次零星下架
    public function testCreateAppointBatchScatterdDeduce()
    {
        $url = 'admin.task.create-appoint-batch-scattered-deduce';

        // 先创建几个批次出来
        $commodity = factory(Commodity::class)->create([
            'user_id' => 80000,
        ]);

        // 占据一个储位
        $storage = factory(WarehouseStorage::class)->create([
            'user_id' => 80000,
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'storage_area' => Warehouse::AREA_RACK,
            'type' => WarehouseStorage::TYPE_BOX,
        ]);

        // 创建批次
        $batchs = factory(WarehouseStorageBoxCommodity::class, 5)->create([
            'warehouse_id' => 1,
            'commodity_id' => $commodity->id,
            'container_id' => $storage->container_id,
            'storage_area' => Warehouse::AREA_RACK,
            'put_on_at' => now()
        ]);
        $batch2 = factory(WarehouseStorageBoxCommodity::class)->create([
            'warehouse_id' => 1,
            'commodity_id' => $commodity->id,
            'container_id' => $storage->container_id,
            'storage_area' => Warehouse::AREA_RACK,
            'put_on_at' => now()
        ]);

        $storage->take_batch_id = $batch2->id;
        $storage->take_batch_time = now()->subDay();
        $storage->save();

        $commodity->addWarehouseMountedCount($batchs->sum('mounted_count') + $batch2->mounted_count, 1);

        // 查看下当前储位产品数量, 确保5个储位的剩余数量 都是 大于0的
        $batchs->each(function ($batch) {
            $this->assertTrue($batch->mounted_count > 0);
        });

        $batchIds = $batchs->pluck('id')->toArray();
        $response = $this->adminSignIn()->post(route($url), [
            'commodity_id' => $commodity->id,
            'batchIds' => $batchIds,
            'warehouse_id' => 1,
        ]);
        $content = $response->json();
        $response->assertOk();
        $task = WarehouseStorageTask::query()
            ->where('id', $content['data']['id'])
            ->first();
        $backlog = WarehouseStorageCommodityBacklog::query()->where('source_id', $task->id)->get();
        // 这里应该有4个下架方案，从4个批次进行下架
        $this->assertCount(5, $backlog);

        // 执行下架，看下下架情况
        $task->finish();

        // 查看下各个批次的情况
        $batchs->each(function ($batch) {
            $batch->refresh();
            // 都应该下掉了
            $this->assertEquals(0, $batch->mounted_count);
        });
        // 剩下的一个批次没有下，数量应该是正常的
        $batch2->refresh();
        $this->assertTrue($batch2->mounted_count > 0);
    }

    public function testCreateTransferWithValidate()
    {
        $url = 'admin.storage-task.create-transfer';
        $response = $this->adminSignIn()->post(route($url));
        $response->assertStatus(400);
        $this->assertEquals('ids 字段必须填写', $response->json('message'));

        $response = $this->adminSignIn()->post(route($url, [
            'ids' => 'asd'
        ]));
        $response->assertStatus(400);
        $this->assertEquals('ids 格式错误', $response->json('message'));

        $response = $this->adminSignIn()->post(route($url, [
            'ids' => '123,asd'
        ]));
        $response->assertStatus(400);
        $this->assertEquals('ids 格式错误', $response->json('message'));

        $storage1 = factory(WarehouseStorage::class)->create([
            'commodity_id' => factory(Commodity::class)->create()->id
        ]);
        $storage2 = factory(WarehouseStorage::class)->create([
            'commodity_id' => factory(Commodity::class)->create()->id
        ]);
        $response = $this->adminSignIn()->post(route($url, [
            'ids' => $storage1->id . ',' . $storage2->id
        ]));
        $response->assertStatus(422);
    }

    public function testFinishWithValidate()
    {
        $url = 'admin.storage-task.finish';
        $response = $this->adminSignIn()->post(route($url));
        $response->assertStatus(400);
        $this->assertEquals('ids 字段必须填写', $response->json('message'));

        $response = $this->adminSignIn()->post(route($url), [
            'ids' => 'ids',
        ]);
        $response->assertStatus(400);
        $this->assertEquals('ids 格式错误', $response->json('message'));

        $response = $this->adminSignIn()->post(route($url), [
            'ids' => '123,asd',
        ]);
        $response->assertStatus(400);
        $this->assertEquals('ids 格式错误', $response->json('message'));

        $task = factory(WarehouseStorageTask::class)->create();
        $response = $this->adminSignIn()->post(route($url), [
            'ids' => $task->id,
        ]);
        $response->assertStatus(200);
    }

    public function testFinishTransferWithValidate()
    {
        $url = 'admin.storage-task.commodity-transfer-finish';
        $response = $this->adminSignIn()->post(route($url));
        $response->assertStatus(400);
        $this->assertEquals('id 字段必须填写', $response->json('message'));

        $response = $this->adminSignIn()->post(route($url, [
            'id' => 'asd'
        ]));
        $response->assertStatus(400);
        $this->assertEquals('id 必须是个整数', $response->json('message'));

        $response = $this->adminSignIn()->post(route($url, [
            'id' => -1
        ]));
        $response->assertStatus(400);
        $this->assertEquals('id 的最小长度为 1 位', $response->json('message'));

        $response = $this->adminSignIn()->post(route($url, [
            'id' => 1,
        ]));
        $response->assertStatus(400);
        $this->assertEquals('container id 字段必须填写', $response->json('message'));

        $response = $this->adminSignIn()->post(route($url, [
            'id' => 1,
            'container_id' => 'asd',
        ]));
        $response->assertStatus(400);
        $this->assertEquals('storage area 字段必须填写', $response->json('message'));

        $response = $this->adminSignIn()->post(route($url, [
            'id' => 1,
            'container_id' => 'asd',
            'storage_area' => 'asd',
        ]));
        $response->assertStatus(400);
        $this->assertEquals('选定的 storage area 是无效的', $response->json('message'));

        $response = $this->adminSignIn()->post(route($url, [
            'id' => 1,
            'container_id' => 'asd',
            'storage_area' => 'rack',
            'order_area' => 'asd',
        ]));
        $response->assertStatus(400);
        $this->assertEquals('选定的 order area 是无效的', $response->json('message'));

        $response = $this->adminSignIn()->post(route($url, [
            'id' => 1,
            'container_id' => 'asd',
            'storage_area' => 'rack',
            'order_area' => 'stack',
            'warehouse_id' => 'asd',
        ]));
        $response->assertStatus(400);
        $this->assertEquals('warehouse id 必须是个整数', $response->json('message'));

        $response = $this->adminSignIn()->post(route($url, [
            'id' => 1,
            'container_id' => 'asd',
            'storage_area' => 'rack',
            'order_area' => 'stack',
            'warehouse_id' => -1,
        ]));
        $response->assertStatus(400);
        $this->assertEquals('warehouse id 的最小长度为 1 位', $response->json('message'));
    }

    /**
     * 测试任务index控制器，相关的控制器
     * @test
     * @group test-warehouse-storage-task-controller-index-filter-ok
     * @return void
     */
    public function testIndexWithFilter()
    {
        // 构造一些数据
        // 首先是不同来源
        $sourceTypes = [
            // 小包转大包
            WarehouseStorageTask::SOURCE_COMMODITIES_CHANGE_TYPE,
            // 大包转小包
            WarehouseStorageTask::SOURCE_BULK_COMMODITY_CHANGE_TYPE,
        ];
        $userIds = [80000, 80001];
        $commodityList = [
            'com1' => factory(Commodity::class)->create(['user_id' => 80000]),
            'com2' => factory(Commodity::class)->create(['user_id' => 80001]),
        ];
        $warehosueIds = [1, 2];
        $statusList = [
            WarehouseStorageTask::STATUS_DRAFT,
            WarehouseStorageTask::STATUS_STARTING,
        ];

        foreach ($sourceTypes as $sourceType) {
            foreach ($userIds as $userId) {
                foreach ($commodityList as $commodity) {
                    foreach ($warehosueIds as $warehosueId) {
                        foreach ($statusList as $status) {
                            $model = factory(WarehouseStorageTask::class)->create([
                                'source_type' => $sourceType,
                                'user_id' => $userId,
                                'commodity_id' => $commodity->id,
                                'status' => $status,
                                'warehouse_id' => $warehosueId,
                            ]);
                            $model->status = $status;
                            $model->warehouse_id = $warehosueId;
                            $model->save();
                        }
                    }
                }
            }
        }

        // 开始进行查询
        $url = route('admin.storage-task.list');
        // 首先全查，看下有多少
        $response = $this->adminSignIn()->get($url);
        $content = json_decode($response->content(), true);
        $response->assertOk();
        // 验证下数量是否正确
        $this->assertEquals(16, $content['data']['total']);

        // 顺便校验一下，应当 append 了 target_barcode 字段；
        //$this->assertArrayHasKey('target_barcode', $content['data']['data'][0]);

        // 测试传递的不是数字
        $requestData = [
            'queryUserIds' => 'abc',
        ];
        $response = $this->adminSignIn()->get($url . '?' . http_build_query($requestData));
        $response->assertStatus(400);

        // 在来个常见的错误
        $requestData['queryUserIds'] = 'user_id:80000';
        $response = $this->adminSignIn()->get($url . '?' . http_build_query($requestData));
        $response->assertStatus(400);

        // 在来个传递超大的错误
        $requestData['queryUserIds'] = '80000000';
        $response = $this->adminSignIn()->get($url . '?' . http_build_query($requestData));
        $response->assertStatus(400);

        // 开始正常传递参数
        $requestData['queryUserIds'] = '80001';
        $response = $this->adminSignIn()->get($url . '?' . http_build_query($requestData));
        $content = json_decode($response->content(), true);
        $response->assertOk();

        // dd($content, WarehouseStorageTask::query()->where('user_id', 80001)->count());

        // 筛选出来8个 是正常的
        $this->assertEquals(8, $content['data']['total']);
        // 看下用户id 是否正确
        $this->assertEquals(80001, $content['data']['data'][0]['user_id']);

        // 进一步筛选一下仓库
        $requestData['warehouseId'] = '1';
        $response = $this->adminSignIn()->get($url . '?' . http_build_query($requestData));
        $content = json_decode($response->content(), true);
        $response->assertOk();

        // 这里查出来 应该也是 8个
        $this->assertEquals(8, $content['data']['total']);
        // 查看下仓库是否正确
        $this->assertEquals(1, $content['data']['data'][0]['warehouse_id']);

        // 批量查询，看是否正常， 此时应该查到有16个任务
        $requestData['queryUserIds'] = '80001,80000';
        $response = $this->adminSignIn()->get($url . '?' . http_build_query($requestData));
        $content = json_decode($response->content(), true);
        $response->assertOk();
        $this->assertEquals(16, $content['data']['total']);



        // 继续深入查询，看下状态
        $requestData['queryUserIds'] = '80001';
        $requestData['status'] = WarehouseStorageTask::STATUS_STARTING;
        $response = $this->adminSignIn()->get($url . '?' . http_build_query($requestData));
        $content = json_decode($response->content(), true);
        $response->assertOk();

        // 查出来应该是4个
        $this->assertEquals(4, $content['data']['total']);
        // 看下状态
        $this->assertEquals(WarehouseStorageTask::STATUS_STARTING, $content['data']['data'][0]['status']);

        // 筛选下商品的 barCode
        unset($requestData['queryUserIds']);
        $requestData['barCode'] = $commodityList['com1']->barCode;
        $response = $this->adminSignIn()->get($url . '?' . http_build_query($requestData));
        $content = json_decode($response->content(), true);
        $response->assertOk();

        // 应该查出来两个
        $this->assertEquals(4, $content['data']['total']);
        // 看下 barCode 是否准确
        $this->assertEquals($commodityList['com1']->barCode, $content['data']['data'][0]['commodity']['barCode']);

        // 接下来 找两个 1 仓库的 一个单， 改下创建时间看下能搜索到不能
        $model = WarehouseStorageTask::query()
            ->where('warehouse_id', 1)
            ->where('user_id', 80000)
            ->first();

        $model->created_at = '2020-01-02 00:00:00';
        $model->save();

        // 添加时间条件 进行查询
        $requestData = [
            'queryDateRange' => '2020-01-01 - 2020-01-03',
        ];
        $response = $this->adminSignIn()->get($url . '?' . http_build_query($requestData));
        $content = json_decode($response->content(), true);
        $response->assertOk();

        // 应该只查询出来了一个单
        $this->assertEquals(1, $content['data']['total']);

        // 看下创建时间是否正常
        // 2020-01-01T16:00:00.000000Z 把 这个时间转换成 正常时间在比对
        $date1 = Carbon::parse('2020-01-02 00:00:00');
        $date2 = Carbon::parse($content['data']['data'][0]['created_at']);
        $this->assertTrue($date1->eq($date2));
    }

    /**
     * @param mixed $commodity
     * @param mixed $taskBulkToCommodity
     * @return \Illuminate\Testing\TestResponse
     */
    public function getListByBarcodeAndAssertSeeTask($barcode, $task, $sourceType): \Illuminate\Testing\TestResponse
    {
        $response = $this->adminSignIn()->get(route('admin.storage-task.list') . '?' . http_build_query([
                'barCode' => $barcode,
                'source_type' => $sourceType,
            ]));
        $response->assertOk()->assertSee($task->id);
        return $response;
    }

    /**
     * @test
     * @group api-params-validate-query
     * @group api-params-validate-query-2
     * @return void
     */
    public function testShow()
    {
        $this->adminSignIn();
        $baseUrl = 'admin.storage-task.show';

        $response = $this->get(route($baseUrl, [
            'id' => 'asd'
        ]));
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('id 必须是个整数', $content['message']);

        $response = $this->get(route($baseUrl, [
            'id' => '-1'
        ]));
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('id 的最小长度为 1 位', $content['message']);
    }

    public function testStartWithValidate()
    {
        $url = 'admin.storage-task.start';
        $response = $this->adminSignIn()->post(route($url, [
            'id' => 'asd'
        ]));
        $response->assertStatus(400);
        $this->assertEquals('id 必须是个整数', $response->json('message'));

        $response = $this->adminSignIn()->post(route($url, [
            'id' => -1
        ]));
        $response->assertStatus(400);
        $this->assertEquals('id 的最小长度为 1 位', $response->json('message'));

        $task = factory(WarehouseStorageTask::class)->create([
            'status' => WarehouseStorageTask::STATUS_DRAFT
        ]);
        $response = $this->adminSignIn()->post(route($url, [
            'id' => $task->id,
        ]));
        $response->assertStatus(422);
    }

    /**
     * @test
     * @group api-params-validate-query
     * @group api-params-validate-query-2
     * @return void
     */
    public function testTransferSearch()
    {
        $this->adminSignIn();
        $baseUrl = 'admin.storage-task.commodity-transfer-search';

        foreach (GeneralParameterValidationParamsTest::validateWarehouseIdError() as $value => $message) {
            $response = $this->get(route($baseUrl, [
                'warehouse_id' => $value,
            ]));
            $response->assertStatus(400);
        }
    }
}
