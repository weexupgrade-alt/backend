<?php

namespace Feature\Admin;

use App\Http\Controllers\ReturnPlan\ReturnPlanEntriesController;
use App\ReturnPlanEntry;
use App\ReturnPlanEntryBox;
use App\ReturnPlanEntryError;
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
        $this->user = User::query()->first();
    }

    /**
     * 校验 showBox 请求
     */
    public function testShowBoxRequest()
    {
        $box = factory(ReturnPlanEntryBox::class)->create();
        $response = $this->adminSignIn()->getJson(
            route('admin.return-plan-entries.show-box', [
                'id' => $box->id])
        );
        $response->assertOk();

        // id 不是整数
        $response = $this->getJson(
            route('admin.return-plan-entries.show-box', [
                'id' => 'abc',
            ])
        );
        $response->assertStatus(400);
        $content = $response->json();
        $this->assertEquals('id 必须是个整数', $content['message']);

        // id 小于 1
        $response = $this->getJson(
            route('admin.return-plan-entries.show-box', [
                'id' => 0,
            ])
        );
        $response->assertStatus(400);
        $content = $response->json();
        $this->assertEquals('id 的最小长度为 1 位', $content['message']);
    }

    /**
     * 校验 search 请求
     * public function rules(): array
     * {
     * return [
     * 'query1' => 'required|string|min:1',
     * 'query2' => 'required|string|min:1',
     * 'query3' => [
     * 'nullable',
     * 'string',
     * function ($attribute, $value, $fail) {
     * if (strlen($this->input('query1')) >= 34 && strlen($value) < 1) {
     * return $fail('query3不能为空');
     * }
     * }
     * ],
     * ];
     * }
     */
    public function testSearchRequest()
    {
        // 登录并获取 Admin 身份
        $this->adminSignIn();

        //  测试合法请求
        $response = $this->getJson(route('admin.return-plan-entries.search', [
            'query1' => 'validTracking1',
            'query2' => 'validTracking2',
            'query3' => 'validTracking3',
        ]));
        $response->assertOk();

        // 测试 query1 为空
        $response = $this->getJson(route('admin.return-plan-entries.search', [
            'query1' => '',
            'query2' => 'query2',
            'query3' => 'query3',
        ]));
        $response->assertStatus(400);
        $content = $response->json();
        $this->assertEquals('query1 字段必须填写', $content['message']);

        // 测试 query2 为空
        $response = $this->getJson(route('admin.return-plan-entries.search', [
            'query1' => 'query1',
            'query2' => '',
            'query3' => 'query3',
        ]));
        $response->assertStatus(400);
        $content = $response->json();
        $this->assertEquals('query2 字段必须填写', $content['message']);

        // 测试 query1 >= 34 长度但 query3 为空
        $response = $this->getJson(route('admin.return-plan-entries.search', [
            'query1' => str_repeat('A', 35),
            'query2' => 'query2',
            'query3' => '',
        ]));
        $response->assertStatus(400);
        $content = $response->json();
        $this->assertEquals('query3不能为空', $content['message']);
    }

    /**
     * 校验 List 请求
     * return [
     * GeneralParameterValidationParams::$validateQueryUserIdBig['rule'],
     * GeneralParameterValidationParams::$validateWarehouseIdBig['rule'],
     * 'queryDateRange' => [
     * 'nullable',
     * 'string',
     * function ($attribute, $value, $fail) {
     * return GeneralParameterValidationParams::validateDateRange($attribute, $value, $fail);
     * },
     * ],
     * 'multiOrderIdOrTrackingNo' => [
     * 'nullable',
     * 'string',
     * ],
     * 'exportExcel' => [
     * 'nullable',
     * 'boolean',
     * ],
     * 'state' => [
     * 'nullable',
     * 'string',
     * 'in:' . implode(
     * ',',
     * [
     * ReturnPlanEntry::STATE_DRAFT,
     * ReturnPlanEntry::STATE_CONFIRMED,
     * ReturnPlanEntry::STATE_CHECKED,
     * ReturnPlanEntry::STATE_CHECKING,
     * ReturnPlanEntry::SHOW_STATE_DELETED,
     * 'stock_take',
     * 'waiting_check'
     * ]
     * ),
     * ],
     * ];
     */
    public function testListRequest()
    {
        // 登录并获取 Admin 身份
        $this->adminSignIn();
        // 创建测试数据
        factory(ReturnPlanEntry::class)->create(['user_id' => 80000]);

        // 测试合法请求
        $response = $this->getJson(route('admin.return-plan-entries.list', [
            'queryUserId' => 80000,
            'warehouseId' => 1,
            'queryDateRange' => '2024-12-01 - 2024-12-31',
            'multiOrderIdOrTrackingNo' => 'trackingNo',
            'exportExcel' => false,
            'state' => 'draft',
        ]));
        $response->assertOk();

        // 测试 warehouseId 非法
        $response = $this->getJson(route('admin.return-plan-entries.list', [
            'queryUserId' => '',
            'warehouseId' => -1,
            'queryDateRange' => '2024-12-01,2024-12-31',
            'multiOrderIdOrTrackingNo' => 'trackingNo',
            'exportExcel' => false,
            'state' => 'draft',
        ]));
        $response->assertStatus(400);
        $content = $response->json();
        $this->assertEquals('warehouse id 的最小长度为 1 位', $content['message']);

        // 测试 queryDateRange 非法
        $response = $this->getJson(route('admin.return-plan-entries.list', [
            'queryUserId' => 80000,
            'warehouseId' => '',
            'queryDateRange' => '2024-12-01,2024-12-31',
            'multiOrderIdOrTrackingNo' => 'trackingNo',
            'exportExcel' => false,
            'state' => 'draft',
        ]));
        $response->assertStatus(400);
        $content = $response->json();
        $this->assertEquals('日期范围格式错误', $content['message']);

        // 测试 exportExcel 非 bool
        $response = $this->getJson(route('admin.return-plan-entries.list', [
            'queryUserId' => 80000,
            'warehouseId' => 1,
            'queryDateRange' => '',
            'multiOrderIdOrTrackingNo' => 'trackingNo',
            'exportExcel' => 123,
            'state' => 'draft',
        ]));
        $response->assertStatus(400);
        $content = $response->json();
        $this->assertEquals('export excel 字符必须是 true 或 false', $content['message']);

        // 测试 state 错误
        $response = $this->getJson(route('admin.return-plan-entries.list', [
            'queryUserId' => 80000,
            'warehouseId' => 1,
            'queryDateRange' => '2024-12-01 - 2024-12-31',
            'multiOrderIdOrTrackingNo' => '',
            'exportExcel' => false,
            'state' => 'draft 1',
        ]));
        $response->assertStatus(400);
        $content = $response->json();
        $this->assertEquals('选定的 状态 是无效的', $content['message']);
    }

    /**
     * 校验 printLabel 请求
     */
    public function testPrintLabelRequest()
    {
        // 登录并获取 Admin 身份
        $this->adminSignIn();
        // 创建测试数据
        $returnPlanEntry = factory(ReturnPlanEntry::class)->create(['user_id' => 80000]);
        factory(ReturnPlanEntryBox::class)->create(['entry_id' => $returnPlanEntry->id]);

        // 测试 id 非法
        $response = $this->getJson(route('admin.return-plan-entries.print-label', [
            'id' => 'abc',
            'type' => 1,
        ]));
        $response->assertStatus(400);
        $content = $response->json();
        $this->assertEquals('id 必须是个整数', $content['message']);

        // 测试 type 非法
        $response = $this->getJson(route('admin.return-plan-entries.print-label', [
            'id' => 1,
            'type' => 'abc',
        ]));
        $response->assertStatus(400);
        $content = $response->json();
        $this->assertEquals('type 必须是个整数', $content['message']);
    }

    /**
     * 校验 destroy 请求
     */
    public function testDestroyRequest()
    {
        // 登录并获取 Admin 身份
        $this->adminSignIn();
        // 创建测试数据
        factory(ReturnPlanEntry::class)->create(['user_id' => 80000]);

        // 测试 id 非法
        $response = $this->deleteJson(route('admin.return-plan-entries.destroy', [
            'return_plan_entry' => 'abc',
        ]));
        $response->assertStatus(400);
        $content = $response->json();
        $this->assertEquals('id 必须是个整数', $content['message']);

        // 测试 id 不存在
        $response = $this->deleteJson(route('admin.return-plan-entries.destroy', [
            'return_plan_entry' => 0,
        ]));
        $response->assertStatus(400);
        $content = $response->json();
        $this->assertEquals('id 的最小长度为 1 位', $content['message']);
    }
}
