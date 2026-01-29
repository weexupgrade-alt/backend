<?php

namespace Tests\Feature\Http\Controllers\Admin;

use App\BackendTask;
use App\Commodity;
use App\ReturnPlanEntry;
use App\ReturnPlanEntryBox;
use App\ReturnPlanEntryBoxItem;
use Tests\FeatureTestCase;

class ReturnPlanEntriesControllerTest extends FeatureTestCase
{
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
     * 各种筛选项测试
     */
    public function testListWhenFilter()
    {
        // 创建一个草稿单
        $returnPlan1 = factory(ReturnPlanEntry::class)->create([
            'warehouse_id' => 1,
        ]);
        $returnPlan1->state = ReturnPlanEntry::STATE_DRAFT;
        $returnPlan1->save();

        // 创建一个已删除的订单
        $returnPlan2 = factory(ReturnPlanEntry::class)->create([
            'warehouse_id' => 1,
        ]);
        $returnPlan2->state = ReturnPlanEntry::STATE_DRAFT;
        $returnPlan2->deleted_at = now();
        $returnPlan2->save();

        // 不带查询条件 查询一下
        $response = $this->adminSignIn()->get(route('admin.return-plan-entries.list'));
        $content = json_decode($response->content(), true);
        $response->assertOk();

        // 不带查询条件的应该只能查到一个没有删除的单
        $this->assertEquals(1, $content['data']['total']);
        $order = $content['data']['data'][0];
        $this->assertEquals(ReturnPlanEntry::STATE_DRAFT, $order['show_state']);
        $this->assertTrue(empty($order['deleted_at']));

        // 接下来查询下 已删除的订单
        $requestData = [
            'state' => 'deleted',
        ];

        $response = $this->adminSignIn()->get(route('admin.return-plan-entries.list') . '?' . http_build_query($requestData));
        $content = json_decode($response->content(), true);
        $response->assertOk();
        // 应该是正常查询，查到了一个已删除的订单， 验证下 show_state 返回的是否正确
        $this->assertEquals(1, $content['data']['total']);
        $order = $content['data']['data'][0];
        $this->assertEquals(ReturnPlanEntry::SHOW_STATE_DELETED, $order['show_state']);
        $this->assertTrue(!empty($order['deleted_at']));
    }

    public function testListSuccess()
    {
        $returnPlan = factory(ReturnPlanEntry::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
        ]);
        $box = factory(ReturnPlanEntryBox::class)->create([
            'entry_id' => $returnPlan->id,
            'trackingNumber' => 'tracking-002',
        ]);
        $response = $this->adminSignIn()->json('GET', route('admin.return-plan-entries.list'), [
            'queryUserId' => $returnPlan->user_id,
            'multiOrderIdOrTrackingNo' => $box->trackingNumber,
            'warehouseId' => $returnPlan->warehouse_id,
        ]);
        $response->assertStatus(200);
        $response->assertSee($returnPlan->id);
    }


    /**
     * 退仓入库清单 - 导出 - 成功
     * @group ReturnPlanEntries
     * @group ExcelExport
     */
    public function testListSuccessWhenExport()
    {
        // 创建一个草稿单
        $returnPlan = factory(ReturnPlanEntry::class)->create([
            'warehouse_id' => 1,
        ]);
        $returnPlan->state = ReturnPlanEntry::STATE_DRAFT;
        $returnPlan->save();
        factory(ReturnPlanEntryBox::class)->create([
            'entry_id' => $returnPlan->id
        ]);
        $response = $this->adminSignIn()->get(
            route('admin.return-plan-entries.list', ['exportExcel' => true])
        );
        $response->assertStatus(200);//异步导出只会返回状态码200，无法断言具体内容
        $responseContent = $response->getContent();
        $responseArray = json_decode($responseContent, true);
        $res = BackendTask::query()->where(['id' => $responseArray['data']['id']])->exists();
        $this->assertTrue($res);
    }

    /**
     * host 端退仓计划默认只能看到近三个月的数据
     */
    public function testListWhenNoFilterLimited3Months()
    {
        $recent = factory(ReturnPlanEntry::class)->create([
            'warehouse_id' => 1,
        ]);

        $ago = factory(ReturnPlanEntry::class)->create([
            'warehouse_id' => 1,
            'created_at' => now()->subMonths(4),
            'updated_at' => now()->subMonths(4),
        ]);

        $response = $this->adminSignIn()->get(route('admin.return-plan-entries.list', [
            'warehouseId' => 1,
        ]));

        $response->assertSee((string)$recent->id)
            ->assertDontSee((string)$ago->id);
    }

    /**
     * host 端退仓计划 SKU 筛选不受三个月限制
     */
    public function testListWhenSkuFilterNotLimited3Months()
    {
        $commodity = factory(Commodity::class)->create([
            'SKU' => 'SKU-RETURN-001',
        ]);

        $recentEntry = factory(ReturnPlanEntry::class)->create([
            'warehouse_id' => 1,
        ]);
        $recentBox = factory(ReturnPlanEntryBox::class)->create([
            'entry_id' => $recentEntry->id,
        ]);
        factory(ReturnPlanEntryBoxItem::class)->create([
            'box_id' => $recentBox->id,
            'commodity_id' => $commodity->id,
        ]);

        $agoEntry = factory(ReturnPlanEntry::class)->create([
            'warehouse_id' => 1,
            'created_at' => now()->subMonths(4),
            'updated_at' => now()->subMonths(4),
        ]);
        $agoBox = factory(ReturnPlanEntryBox::class)->create([
            'entry_id' => $agoEntry->id,
        ]);
        factory(ReturnPlanEntryBoxItem::class)->create([
            'box_id' => $agoBox->id,
            'commodity_id' => $commodity->id,
        ]);

        $response = $this->adminSignIn()->get(route('admin.return-plan-entries.list', [
            'warehouseId' => 1,
            'SKU' => $commodity->SKU,
        ]));

        $response->assertSee((string)$recentEntry->id)
            ->assertSee((string)$agoEntry->id);
    }
}
