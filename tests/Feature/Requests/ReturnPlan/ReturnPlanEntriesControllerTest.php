<?php

namespace Tests\Feature\Requests\ReturnPlan;

use App\Http\Controllers\ReturnPlan\ReturnPlanEntriesController;
use App\Rules\SnowflakeId;
use App\User;
use Database\Seeders\TestingSeeder;
use Tests\FeatureTestCase;

class ReturnPlanEntriesControllerTest extends FeatureTestCase
{
    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
        $userInfo = User::where(['id' => 80000])->first();
        $this->userId = $userInfo->id;
        $this->signIn($userInfo);
    }

    /**
     * 校验required
     * @group request
     */
    public function testRequired()
    {
        $data = [
            'file' => null,
        ];
        $response = $this->postJson(route('return-plan.return-plan-entries.batch-store'), $data);
        $response->assertStatus(400);
        // 断言返回的json中message
        $response->assertJsonPath('message', 'file 字段必须填写');
    }

    /**
     * 校验file类型
     */
    public function testFileType()
    {
        $data = [
            'file' => 'string',
        ];
        $response = $this->postJson(route('return-plan.return-plan-entries.batch-store'), $data);
        $response->assertStatus(400);
        // 断言返回的json中message
        $response->assertJsonPath('message', 'file 必须是文件');
    }

    /**
     * 测试 BatchConfirm 请求
     * @group rere
     */
    public function testBatchConfirm()
    {
        $data = [
            'ids' => [1, 2, 3],
        ];
        $response = $this->patchJson(route('return-plan.return-plan-entries.batch-confirm'), $data);
        $response->assertStatus(200);
        // 断言返回的json中message
        $response->assertJsonPath('message', '操作成功');
    }

    /**
     * 测试 BatchConfirm 请求 - required
     */
    public function testBatchConfirmRequired()
    {
        $data = [
            'ids' => null,
        ];
        $response = $this->patchJson(route('return-plan.return-plan-entries.batch-confirm'), $data);
        $response->assertStatus(400);
        // 断言返回的json中message
        $response->assertJsonPath('message', 'ids 字段必须填写');
    }

    /**
     * 测试 BatchConfirm 请求 - array
     */
    public function testBatchConfirmArray()
    {
        $data = [
            'ids' => 'string',
        ];
        $response = $this->patchJson(route('return-plan.return-plan-entries.batch-confirm'), $data);
        $response->assertStatus(400);
        // 断言返回的json中message
        $response->assertJsonPath('message', 'ids 必须是个数组');
    }

    /**
     * 测试 BatchConfirm 请求 - ids.* required
     */
    public function testBatchConfirmIdsRequired()
    {
        $data = [
            'ids' => [1, 2, null],
        ];
        $response = $this->patchJson(route('return-plan.return-plan-entries.batch-confirm'), $data);
        $response->assertStatus(400);
        // 断言返回的json中message
        $response->assertJsonPath('message', 'ids.2 字段必须填写');
    }

    /**
     * 测试 BatchConfirm 请求 - ids.* integer
     */
    public function testBatchConfirmIdsInteger()
    {
        $data = [
            'ids' => [1, 2, 'string'],
        ];
        $response = $this->patchJson(route('return-plan.return-plan-entries.batch-confirm'), $data);
        $response->assertStatus(400);
        // 断言返回的json中message
        $response->assertJsonPath('message', 'ids.2 必须是个整数');
    }

    /**
     * 测试 BatchConfirm 请求 - ids.* min:1
    */
    public function testBatchConfirmIdsInteger2()
    {
        $data = [
            'ids' => [1, 2, 0],
        ];
        $response = $this->patchJson(route('return-plan.return-plan-entries.batch-confirm'), $data);
        $response->assertStatus(400);
        // 断言返回的json中message
        $response->assertJsonPath('message', 'ids.2 的最小长度为 1 位');
    }

    /**
     * 测试 Index 请求  - state string
     */
    public function testIndexStateString()
    {
        $data = [
            'state' => 1,
        ];
        $response = $this->getJson(route('return-plan.return-plan-entries.index', $data));
        $response->assertStatus(400);
        // 断言返回的json中message
        $response->assertJsonPath('message', '选定的 状态 是无效的');
        // 成功
        $data = [
            'state' => 'draft',
        ];
        $response = $this->getJson(route('return-plan.return-plan-entries.index', $data));
        $response->assertStatus(200);
    }

    /**
     * 测试 Index 请求  - state in
     */
    public function testIndexStateIn()
    {
        $data = [
            'state' => 'string',
        ];
        $response = $this->getJson(route('return-plan.return-plan-entries.index', $data));
        $response->assertStatus(400);
        // 断言返回的json中message
        $response->assertJsonPath('message', '选定的 状态 是无效的');
        // 成功
        $data = [
            'state' => 'draft',
        ];
        $response = $this->getJson(route('return-plan.return-plan-entries.index', $data));
        $response->assertStatus(200);
    }

    /**
     * 测试 Index 请求  - entryId integer
     */
    public function testIndexEntryIdInteger()
    {
        $data = [
            'entryId' => 'string'
        ];
        $response = $this->getJson(route('return-plan.return-plan-entries.index', $data));
        $response->assertStatus(400);
        // 断言返回的json中message
        $response->assertJsonPath('message', 'entry id 必须是个整数');
        // 成功
        $data = [
            'entryId' => 1,
        ];
        $response = $this->getJson(route('return-plan.return-plan-entries.index', $data));
        $response->assertStatus(200);
    }

    /**
     * 测试 Index 请求  - warehouseId integer
     */
    public function testIndexWarehouseIdInteger()
    {
        $data = [
            'warehouseId' => 'string'
        ];
        $response = $this->getJson(route('return-plan.return-plan-entries.index', $data));
        $response->assertStatus(400);
        // 断言返回的json中message
        $response->assertJsonPath('message', 'warehouse id 必须是个整数');
        // 成功
        $data = [
            'warehouseId' => 1,
        ];
        $response = $this->getJson(route('return-plan.return-plan-entries.index', $data));
        $response->assertStatus(200);
    }

    /**
     * 测试 Index 请求  - queryDateRange string
     */
    public function testIndexQueryDateRangeString()
    {
        $data = [
            'queryDateRange' => 1
        ];
        $response = $this->getJson(route('return-plan.return-plan-entries.index', $data));
        $response->assertStatus(400);
        // 断言返回的json中message
        $response->assertJsonPath('message', '日期范围格式错误');
    }

    /**
     * 测试 Index 请求  - queryDateRange function
     */
    public function testIndexQueryDateRangeFunction()
    {
        $data = [
            'queryDateRange' => 'string'
        ];
        $response = $this->getJson(route('return-plan.return-plan-entries.index', $data));
        $response->assertStatus(400);
        // 断言返回的json中message
        $response->assertJsonPath('message', '日期范围格式错误');
        // 成功
        $data = [
            'queryDateRange' => '2021-01-01 - 2021-01-02',
        ];
        $response = $this->getJson(route('return-plan.return-plan-entries.index', $data));
        $response->assertStatus(200);
    }

    /**
     * 测试 Index 请求  - exportExcel boolean
     */
    public function testIndexExportExcelBoolean()
    {
        $data = [
            'exportExcel' => 'string'
        ];
        $response = $this->getJson(route('return-plan.return-plan-entries.index', $data));
        $response->assertStatus(400);
        // 断言返回的json中message
        $response->assertJsonPath('message', 'export excel 字符必须是 true 或 false');
        // 成功
        $data = [
            'exportExcel' => true,
        ];
        $response = $this->getJson(route('return-plan.return-plan-entries.index', $data));
        $response->assertStatus(200);
    }

    /**
     * 测试 Show 请求  - id integer
     */
    public function testShowIdInteger()
    {
        $response = $this->getJson(route('return-plan.return-plan-entries.show', ['return_plan_entry' => 'string']));
        $response->assertStatus(400);
        // 断言返回的json中message
        $response->assertJsonPath('message', 'id 必须是个整数');
    }

    /**
     * 测试 Show 请求  - id min:1
     */
    public function testShowIdMin1()
    {
        // 传 0，应该返回 400 错误
        $response = $this->getJson(route('return-plan.return-plan-entries.show', ['return_plan_entry' => 0]));
        $response->assertStatus(400);
        $response->assertJsonPath('message', 'id 的最小长度为 1 位');
    }

    /**
     * 测试 edit 请求  - id integer
     */
    public function testEditIdInteger()
    {
        $response = $this->getJson(route('return-plan.return-plan-entries.edit', ['return_plan_entry' => 'string']));
        $response->assertStatus(400);
        // 断言返回的json中message
        $response->assertJsonPath('message', 'id 必须是个整数');
    }

    /**
     * 测试 edit 请求  - id min:1
     */
    public function testEditIdMin1()
    {
        // 传 0，应该返回 400 错误
        $response = $this->getJson(route('return-plan.return-plan-entries.edit', ['return_plan_entry' => 0]));
        $response->assertStatus(400);
        $response->assertJsonPath('message', 'id 的最小长度为 1 位');
    }

    /**
     * 测试 store 请求 - 不传参数
     */
    public function testStore()
    {

        $response = $this->postJson(route('return-plan.return-plan-entries.store'));
        $response->assertStatus(400);
        //data 字段必须填写
        $response->assertJsonPath('message', 'data 字段必须填写');
        //把 data 加上
        $data = [
            'data' => [
                'is_truck' => true,
                'is_check_repair' => true,
                'type' => 'string',
                'boxes' => [
                    [
                        'box_id' => 1,
                        'items' => [
                            [
                                'id' => 1,
                                'count' => 1,
                            ]
                        ],
                        'trackingNumber' => 'string',
                    ]
                ]
            ],
        ];
        $response = $this->postJson(route('return-plan.return-plan-entries.store', $data));
        $response->assertStatus(400);
        //data.hasCantSoldBarcodes 字段必须填写
        $response->assertJsonPath('message', 'data.has cant sold barcodes 字段必须填写');
        //把 data.hasCantSoldBarcodes 加上
        $data['data']['hasCantSoldBarcodes'] = true;
        $response = $this->postJson(route('return-plan.return-plan-entries.store', $data));
        $response->assertStatus(200);
    }

    /**
     * 测试 Print 请求  - id integer
     */
    public function testPrintIdInteger()
    {
        $response = $this->getJson(route('return-plan.return-plan-entries.print', ['id' => 'string']));
        $response->assertStatus(400);
        // 断言返回的json中message
        $response->assertJsonPath('message', 'id 必须是个整数');
    }

    /**
     * 测试 Confirm 请求  - id integer
     */
    public function testConfirmInteger()
    {
        $response = $this->patchJson(route('return-plan.return-plan-entries.confirm', ['id' => 'string']));
        $response->assertStatus(400);
        // 断言返回的json中message
        $response->assertJsonPath('message', 'id 必须是个整数');
    }
}
