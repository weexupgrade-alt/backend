<?php

namespace Feature\Http\Controllers\Home;

use App\Commodity;
use App\Models\WarehouseStorageTask;
use App\User;
use Carbon\Carbon;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\old\FeatureTestCase;

class WarehouseStorageTaskControllerTest extends FeatureTestCase
{
    use DatabaseTransactions;
    use WithFaker;

    protected $user;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);

        $user = User::query()->first();
        $this->user = $user;
        $this->mockMessageServer();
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
        $userIds = [$this->user->id];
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
        $url = route('home.storage-task.list');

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
        $response = $this->signIn($this->user)->get($url . '?' . http_build_query($requestData));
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
}
