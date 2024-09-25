<?php

namespace Http\Controllers\Admin\WarehouseStorageTaskControllerTest;

use App\BulkCommodity;
use App\Commodity;
use App\Models\WarehouseStorageTask;
use Carbon\Carbon;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\TestCase;
use Tests\Traits\SignIn;

class IndexTest extends TestCase
{
    // 重置数据
    use DatabaseTransactions;

    // 方便登陆
    use SignIn;
    use WithFaker;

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
                    'key' => 'CHARGE_NAME_CHANGE_BARCODE',
                    'chinese_name' => 'CHARGE_NAME_CHANGE_BARCODE',
                    'name' => 'CHARGE_NAME_CHANGE_BARCODE',
                ],
            ]);
        });
        if (!defined('LARAVEL_START')) {
            define('LARAVEL_START', microtime(true));
        }
    }

    /**
     * 测试任务index控制器，相关的控制器
     * @test
     * @group test-warehouse-storage-task-controller-index-filter-ok
     * @return void
     */
    public function testIndexFilter()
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
            'com1' => factory(Commodity::class)->create(),
            'com2' => factory(Commodity::class)->create(),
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
        $requestData['barCode'] = $commodityList['com1']->barCode;
        $response = $this->adminSignIn()->get($url . '?' . http_build_query($requestData));
        $content = json_decode($response->content(), true);
        $response->assertOk();

        // 应该查出来两个
        $this->assertEquals(2, $content['data']['total']);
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
     * @group testIndexFilterSkuAndBarcode
     * @return void
     */
    public function testIndexFilterSkuAndBarcode()
    {
        $userId = 80000;
        $bulkCommodity = factory(BulkCommodity::class)->create([
            'user_id' => $userId,
        ]);
        $commodity = factory(Commodity::class)->create([
            'user_id' => 80000,
            'SKU' => $bulkCommodity->SKU,
        ]);
        // 测试大转小任务
        $taskBulkToCommodity = factory(WarehouseStorageTask::class)->create([
            'source_type' => $this->faker->randomElement([
                WarehouseStorageTask::SOURCE_BULK_COMMODITY_CHANGE_TYPE,
                WarehouseStorageTask::SOURCE_RETURN_PLAN_COMMODITY_CHANGE_TYPE,
            ]),
            'user_id' => 80000,
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
        ]);
        // 大转小任务，按照 大宗 小包商品的 sku / barcode 搜索，应当都能搜索出这个商品
        $this->getListByBarcodeAndAssertSeeTask($commodity->barCode, $taskBulkToCommodity, WarehouseStorageTask::SOURCE_BULK_COMMODITY_CHANGE_TYPE);
        $this->getListByBarcodeAndAssertSeeTask($commodity->SKU, $taskBulkToCommodity, WarehouseStorageTask::SOURCE_BULK_COMMODITY_CHANGE_TYPE);
        //$this->getListByBarcodeAndAssertSeeTask($bulkCommodity->barCode, $taskBulkToCommodity, WarehouseStorageTask::SOURCE_BULK_COMMODITY_CHANGE_TYPE);
        //$this->getListByBarcodeAndAssertSeeTask($bulkCommodity->SKU, $taskBulkToCommodity, WarehouseStorageTask::SOURCE_BULK_COMMODITY_CHANGE_TYPE);

        // 测试小转大任务
        $taskCommodityToBulk = factory(WarehouseStorageTask::class)->create([
            'source_type' => WarehouseStorageTask::SOURCE_COMMODITIES_CHANGE_TYPE,
            'user_id' => 80000,
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
        ]);
        $taskCommodityToBulk->log()->create([
            'meta' => [
                'new_barCode' => $bulkCommodity->barCode,
            ],
        ]);
        $this->getListByBarcodeAndAssertSeeTask($commodity->barCode, $taskCommodityToBulk, WarehouseStorageTask::SOURCE_COMMODITIES_CHANGE_TYPE);
        $this->getListByBarcodeAndAssertSeeTask($commodity->SKU, $taskCommodityToBulk, WarehouseStorageTask::SOURCE_COMMODITIES_CHANGE_TYPE);
        $this->getListByBarcodeAndAssertSeeTask($bulkCommodity->barCode, $taskCommodityToBulk, WarehouseStorageTask::SOURCE_COMMODITIES_CHANGE_TYPE);
        $this->getListByBarcodeAndAssertSeeTask($bulkCommodity->SKU, $taskCommodityToBulk, WarehouseStorageTask::SOURCE_COMMODITIES_CHANGE_TYPE);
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
}
