<?php

namespace Tests\Feature\Http\Controllers\ReturnPlan;

use App\Commodity;
use App\Models\Acl\WarehouseCommodity;
use App\Models\Acl\WarehouseUser;
use App\ReturnPlanEntry;
use App\ReturnPlanEntryBox;
use App\ReturnPlanEntryBoxItem;
use App\User;
use Database\Seeders\TestingSeeder;
use Tests\FeatureTestCase;

class ReturnPlanEntriesControllerTest extends FeatureTestCase
{
    private $userId;
    private $warehouseId;

    public function setUp(): void
    {
        parent::setUp();
        $this->mockUserPanel([]);
        $userInfo = User::where(['id' => 80000])->first();
        $this->userId = $userInfo->id;
        $this->signIn($userInfo);
        $this->warehouseId = $userInfo->default_warehouse;
    }

    /**
     * 校验required
     * @group request
     */
    public function testBatchStoreWhenFileRequired()
    {
        $data = [
            'file' => null,
        ];
        $response = $this->postJson(route('return-plan.return-plan-entries.batch-store'), $data);
        $response->assertStatus(400);
        // 断言返回的json中message
        $response->assertJsonPath('message', '上传文件为空');
    }

    /**
     * 校验file类型
     */
    public function testBatchStoreWhenFileTypeInvalid()
    {
        $data = [
            'file' => 'string',
        ];
        $response = $this->postJson(route('return-plan.return-plan-entries.batch-store'), $data);
        $response->assertStatus(400);
        // 断言返回的json中message
        $response->assertJsonPath('message', '文件必须是文件类型');
    }

    /**
     * 测试 BatchConfirm 请求
     * @group rere
     */
    public function testBatchConfirmWhenIdsValid()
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
    public function testBatchConfirmWhenIdsRequired()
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
    public function testBatchConfirmWhenIdsNotArray()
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
    public function testBatchConfirmWhenIdsItemRequired()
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
    public function testBatchConfirmWhenIdsItemNotInteger()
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
    public function testBatchConfirmWhenIdsItemLessThanMin()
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
    public function testIndexWhenStateNotString()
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
    public function testIndexWhenStateNotInEnum()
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
     * 测试 Index 请求  - entryId
     */
    public function testIndexWhenEntryIdValid()
    {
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
    public function testIndexWhenWarehouseIdNotInteger()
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
    public function testIndexWhenQueryDateRangeNotString()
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
    public function testIndexWhenQueryDateRangeInvalid()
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
     * 用户端默认只能看到近三个月的数据
     */
    public function testIndexWhenNoFilterLimited3Months()
    {
        $entryToday = factory(ReturnPlanEntry::class)->create([
            'user_id' => $this->user->id,
            'warehouse_id' => 1,
        ]);

        $entryAgo = factory(ReturnPlanEntry::class)->create([
            'user_id' => $this->user->id,
            'warehouse_id' => 1,
            'created_at' => now()->subMonths(4),
        ]);

        $response = $this->getJson(route('return-plan.return-plan-entries.index', [
            'warehouseId' => 1,
        ]));

        $response->assertSee((string)$entryToday->id)
            ->assertDontSee((string)$entryAgo->id);
    }

    /**
     * 用户端 SKU 筛选不再只看三个月
     */
    public function testIndexWhenSkuFilterNotLimited3Months()
    {
        $sku = 'RETURN-PLAN-SKU-001';
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
            'SKU' => $sku,
        ]);

        $entryToday = factory(ReturnPlanEntry::class)->create([
            'user_id' => $this->user->id,
            'warehouse_id' => 1,
        ]);
        $boxToday = factory(ReturnPlanEntryBox::class)->create([
            'entry_id' => $entryToday->id,
        ]);
        factory(ReturnPlanEntryBoxItem::class)->create([
            'box_id' => $boxToday->id,
            'commodity_id' => $commodity->id,
            'count' => 1,
            'mounted_count' => 1,
        ]);

        $entryAgo = factory(ReturnPlanEntry::class)->create([
            'user_id' => $this->user->id,
            'warehouse_id' => 1,
            'created_at' => now()->subMonths(4),
        ]);
        $boxAgo = factory(ReturnPlanEntryBox::class)->create([
            'entry_id' => $entryAgo->id,
        ]);
        factory(ReturnPlanEntryBoxItem::class)->create([
            'box_id' => $boxAgo->id,
            'commodity_id' => $commodity->id,
            'count' => 1,
            'mounted_count' => 1,
        ]);

        $response = $this->getJson(route('return-plan.return-plan-entries.index', [
            'warehouseId' => 1,
            'SKU' => $sku,
        ]));

        $response->assertSee((string)$entryToday->id)
            ->assertSee((string)$entryAgo->id);
    }

    /**
     * 测试 Index 请求  - exportExcel boolean
     */
    public function testIndexWhenExportExcelNotBoolean()
    {
        $data = [
            'exportExcel' => 'string'
        ];
        $response = $this->getJson(route('return-plan.return-plan-entries.index', $data));
        $response->assertStatus(400);
        // 断言返回的json中message
        $response->assertJsonPath('message', '选定的 export excel 是无效的');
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
    public function testShowWhenIdNotInteger()
    {
        $response = $this->getJson(route('return-plan.return-plan-entries.show', ['return_plan_entry' => 'string']));
        $response->assertStatus(400);
        // 断言返回的json中message
        $response->assertJsonPath('message', 'id 必须是个整数');
    }

    /**
     * 测试 Show 请求  - id min:1
     */
    public function testShowWhenIdLessThanMin()
    {
        // 传 0，应该返回 400 错误
        $response = $this->getJson(route('return-plan.return-plan-entries.show', ['return_plan_entry' => 0]));
        $response->assertStatus(400);
        $response->assertJsonPath('message', 'id 的最小长度为 1 位');
    }

    /**
     * 测试 edit 请求  - id integer
     */
    public function testEditWhenIdNotInteger()
    {
        $response = $this->getJson(route('return-plan.return-plan-entries.edit', ['return_plan_entry' => 'string']));
        $response->assertStatus(400);
        // 断言返回的json中message
        $response->assertJsonPath('message', 'id 必须是个整数');
    }

    /**
     * 测试 edit 请求  - id min:1
     */
    public function testEditWhenIdLessThanMin()
    {
        // 传 0，应该返回 400 错误
        $response = $this->getJson(route('return-plan.return-plan-entries.edit', ['return_plan_entry' => 0]));
        $response->assertStatus(400);
        $response->assertJsonPath('message', 'id 的最小长度为 1 位');
    }

    /**
     * 测试 store 请求 - 不传参数
     */
    public function testCreateWhenDataValidation()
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
                        'trackingNumber' => 'string§§§§',
                    ]
                ],
            ],
        ];
        $response = $this->postJson(route('return-plan.return-plan-entries.store', $data));
        $response->assertStatus(400);
        $response->assertJsonPath('message', 'data.boxes.0.trackingNumber 格式是无效的');
        $data['data']['boxes'][0]['trackingNumber'] = 'admin123456';
        $response = $this->postJson(route('return-plan.return-plan-entries.store', $data));
        $response->assertStatus(200);
    }

    /**
     * 测试 Print 请求  - id integer
     */
    public function testCreateWhenPrintIdNotInteger()
    {
        $response = $this->getJson(route('return-plan.return-plan-entries.print', ['id' => 'string']));
        $response->assertStatus(400);
        // 断言返回的json中message
        $response->assertJsonPath('message', 'id 必须是个整数');
    }

    /**
     * 测试 Confirm 请求  - id integer
     */
    public function testConfirmWhenIdNotInteger()
    {
        $response = $this->patchJson(route('return-plan.return-plan-entries.confirm', ['id' => 'string']));
        $response->assertStatus(400);
        // 断言返回的json中message
        $response->assertJsonPath('message', 'id 必须是个整数');
    }

    /**
     * 测试 Confirm 请求  - 成功
     */
    public function testConfirmSuccess()
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->userId
        ]);

        $entry = factory(ReturnPlanEntry::class)->create([
            'user_id' => $this->userId,
            'warehouse_id' => $this->warehouseId,
            'state' => ReturnPlanEntry::STATE_DRAFT,
        ]);

        $box = factory(ReturnPlanEntryBox::class)->create([
            'entry_id' => $entry->id,
            'boxId' => 1,
        ]);

        factory(ReturnPlanEntryBoxItem::class)->create([
            'box_id' => $box->id,
            'commodity_id' => $commodity->id,
            'count' => 1,
            'mounted_count' => 1,
        ]);

        $response = $this->patchJson(route('return-plan.return-plan-entries.confirm', ['id' => $entry->id]));
        $response->assertStatus(200);

        $this->assertEquals(ReturnPlanEntry::STATE_CONFIRMED, $entry->refresh()->state);

        // 仓库-产品关系，仓库客户关系是否建立
        $this->assertTrue(
            WarehouseCommodity::query()
                ->where([
                    'warehouse_id' => $this->warehouseId,
                    'commodity_id' => $commodity->id,
                ])
                ->exists()
        );

        $this->assertTrue(
            WarehouseUser::query()
                ->where([
                    'warehouse_id' => $this->warehouseId,
                    'user_id' => $this->userId,
                ])
                ->exists()
        );
    }
}
