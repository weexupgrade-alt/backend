<?php

namespace Feature\Admin;

use App\ReturnPlanEntry;
use App\ReturnPlanEntryBox;
use App\Services\Business\AsyncTask\ExcelReader\Service\ExcelReader;
use App\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Support\Facades\Redis;
use Tests\old\FeatureTestCase;

// @codingStandardsIgnoreStart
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
            'query1' => 'RP811762501230006',
        ]));
        $response->assertOk();

        $response = $this->getJson(route('admin.return-plan-entries.search', [
            'query1' => '9876543219876543219876543219876543',
        ]));
        $response->assertOk();

        $response = $this->getJson(route('admin.return-plan-entries.search', [
            'query1' => 'xx7654321987654321987654321987654s',
        ]));
        $response->assertExactJson([
            'message' => "Tracking 格式无效，仅支持: 'PAGM' 开头, 'GF' 开头, 'UUS' 开头, '1Z' 开头(18位), '420' 开头(30位), 或长度为 34, 22, 12 的纯数字。",
            'code' => 422,
        ]);

        // 测试 query1 为空
        $response = $this->getJson(route('admin.return-plan-entries.search', [
            'query1' => '',
        ]));
        $response->assertStatus(400);
        $content = $response->json();
        // @codingStandardsIgnoreLine
        $this->assertEquals('query1 字段必须填写', $content['message']);

        // 测试 query1 >= 34 长度但 query3 为空
        $response = $this->getJson(route('admin.return-plan-entries.search', [
            'query1' => str_repeat('R', 34),
        ]));
        $response->assertStatus(422);
        $content = $response->json();
        // @codingStandardsIgnoreLine
        $this->assertEquals('query3不能为空', $content['message']);
    }

    /**
     * 校验 List 请求
     * return [
     * GeneralParameterValidationParams::validateQueryUserIdBig()['rule'],
     * GeneralParameterValidationParams::validateWarehouseIdBig()['rule'],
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
        $this->assertEquals('选定的 export excel 是无效的', $content['message']);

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

    /**
     * 测试异步导入中的订单（表字段为导入中），测试我查询出库单列表
     * 预期：查不到这条记录被过滤了
     *
     * @group async-import-ing22
     */
    public function testGetListAsyncImporting()
    {
        // 保证 redis 缓存是干净的
        Redis::del(ReturnPlanEntry::IMPORT_ING_ID_LIST_REDIS_KEY);
        // 登录并获取 Admin 身份
        $this->adminSignIn();
        // 创建测试数据
        $order = factory(ReturnPlanEntry::class)->create([
            'user_id' => $this->user->id,
            'warehouse_id' => 1
        ]);

        // 测试合法请求
        $response = $this->getJson(route('admin.return-plan-entries.list', [
            'queryUserId' => 80000,
            'warehouseId' => 1,
            'exportExcel' => false,
            'state' => 'draft',
        ]));

        $response->assertStatus(200)
            ->assertJson([
                'data' => [
                    'total' => 1,
                ],
            ]);

        // 设置导入状态为导入中
        $order->import_status = ExcelReader::$importStatusIng;
        $order->save();

        // 查询该是不存在该条记录的
        $response = $this->getJson(route('admin.return-plan-entries.list', [
            'queryUserId' => 80000,
            'warehouseId' => 1,
            'exportExcel' => false,
            'state' => 'draft',
        ]));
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
     * @group async-import-ing22
     */
    public function testGetListAsyncImportingRedis()
    {
        // 登录并获取 Admin 身份
        $this->adminSignIn();
        // 创建测试数据
        $order = factory(ReturnPlanEntry::class)->create([
            'user_id' => $this->user->id,
            'warehouse_id' => 1
        ]);

        // 测试合法请求
        $response = $this->getJson(route('admin.return-plan-entries.list', [
            'queryUserId' => 80000,
            'warehouseId' => 1,
            'exportExcel' => false,
            'state' => 'draft',
        ]));

        $response->assertStatus(200)
            ->assertJson([
                'data' => [
                    'total' => 1,
                ],
            ]);

        // 加上导入中 缓存的 ids 集合
        $redis = Redis::connection();
        $redis->lpush(ReturnPlanEntry::IMPORT_ING_ID_LIST_REDIS_KEY, $order->id);

        // 获取列表应该不存在该条记录的
        $response = $this->getJson(route('admin.return-plan-entries.list', [
            'queryUserId' => 80000,
            'warehouseId' => 1,
            'exportExcel' => false,
            'state' => 'draft',
        ]));
        $response->assertStatus(200)
            ->assertJson([
                'data' => [
                    'total' => 0,
                ],
            ]);

        // 移除缓存 应该是 1
        $redis->lrem($order::IMPORT_ING_ID_LIST_REDIS_KEY, 0, $order->id);

        $response = $this->getJson(route('admin.return-plan-entries.list', [
            'queryUserId' => 80000,
            'warehouseId' => 1,
            'exportExcel' => false,
            'state' => 'draft',
        ]));

        $response->assertStatus(200)
            ->assertJson([
                'data' => [
                    'total' => 1,
                ],
            ]);
    }
}
// @codingStandardsIgnoreEnd
