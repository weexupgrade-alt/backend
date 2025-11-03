<?php

namespace Tests\Feature\Admin;

use App\AdminUser;
use App\BackendTask;
use App\Commodity;
use App\Jobs\Kafka\AdminBulkOutboundOrderGetLabels;
use App\Jobs\Kafka\AdminBulkOutboundOrderPrintLabels;
use App\Jobs\Temu\CustomerLabelOrderDeleteStatus;
use App\Jobs\Temu\OrderDeleteStatus;
use App\Jobs\Tiktok\CustomerLabelOrderRequestCancel;
use App\Jobs\Tiktok\OrderRequestCancel;
use App\Models\Async\ExportOrder;
use App\Models\HybridPickingOrderJob;
use App\Models\HybridPickingOrderJobTask;
use App\Models\RobotOrderJob;
use App\Models\RobotOrderJobTask;
use App\Models\Temu\TemuQueryBatchOrderList;
use App\Models\Temu\TemuQueryCustomerLabelBatchOrderList;
use App\Models\Tiktok\TkOrderOutboundOrderMap;
use App\Models\Tiktok\TkOriginalOrder;
use App\OrderAddress;
use App\OrderItem;
use App\OutboundOrder;
use App\OutboundOrderPickingBatch;
use App\Services\Business\AsyncTask\ExcelReader\Service\ExcelReader;
use App\Services\Business\BackendTask\BTaskAdminBulkOutboundOrderGetLabels;
use App\Services\Business\BackendTask\BTaskAdminBulkOutboundOrderPrintLabels;
use App\User;
use Carbon\Carbon;
use Database\Seeders\AdminUserSeeder;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;
use Lauthz\Facades\Enforcer;
use Tests\FeatureTestCase;
use Tests\Traits\SignIn;

// @codingStandardsIgnoreStart
class OutboundOrdersControllerTest extends FeatureTestCase
{
    use WithFaker;
    use SignIn;

    private $adminUser;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
        $this->adminUser = AdminUser::query()->find(1);
    }


    /**
     * 小包出库搜索 - 成功
     * @group OutboundOrders3
     */
    public function testOutboundOrdersSearchSuccess()
    {
        $order = factory(OutboundOrder::class)->create([
            'warehouse_id' => $this->adminUser->default_warehouse,
        ]);
        // 发货地址
        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id
        ]);
        $commodity = factory(Commodity::class)->create();
        factory(OrderItem::class)->create([
            'orderable_id' => $order->id,
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodity->id,
            'count' => 1,
        ]);
        $order->changeState(OutboundOrder::STATE_SORTED);
        $response = $this->adminSignIn()->get(
            route('admin.outbound-orders.search', [
                'query1' => $order->orderId,
                'query2' => $order->orderId,
                'query3' => $order->orderId,
            ])
        );
        $response->assertOk();
        $data = $response->json();
        $this->assertEquals($data['data']['width'], $order->width);
        $this->assertEquals($data['data']['length'], $order->length);
        $this->assertEquals($data['data']['height'], $order->height);
        $this->assertEquals($data['data']['height'], $order->height);
        $this->assertArrayHasKey('ship_to', $data['data']);

        // tracking 搜索 34 位
        $order->tracking_no = str_pad(random_int(1, 999), 34, '0', STR_PAD_LEFT);
        $order->save();
        $response = $this->adminSignIn()->get(
            route('admin.outbound-orders.search', [
                'query1' => $order->tracking_no,
                'query2' => $order->tracking_no,
                'query3' => $order->tracking_no,
            ])
        );

        $response->assertOk();
        $data = $response->json();
        $this->assertEquals($data['data']['width'], $order->width);
        $this->assertEquals($data['data']['length'], $order->length);
        $this->assertEquals($data['data']['height'], $order->height);
        $this->assertEquals($data['data']['height'], $order->height);
        $this->assertArrayHasKey('ship_to', $data['data']);

        // tracking 搜索，半年之前的订单
        $order->created_at = Carbon::now()->subMonths(7);
        $order->save();

        $response = $this->adminSignIn()->get(
            route('admin.outbound-orders.search', [
                'query1' => $order->tracking_no,
                'query2' => $order->tracking_no,
                'query3' => $order->tracking_no,
            ])
        );
        $response->assertStatus(422);
        // @codingStandardsIgnoreLine
        $response->assertSee('未找到订单记录');

        // 订单所属仓库与当前登录用户仓库不一致
        $order->created_at = Carbon::now();
        $order->warehouse_id = $order->warehouse_id + 1;
        $order->save();

        $response = $this->adminSignIn()->get(
            route('admin.outbound-orders.search', [
                'query1' => $order->tracking_no,
                'query2' => $order->tracking_no,
                'query3' => $order->tracking_no,
            ])
        );

        $response->assertStatus(422);
        $response->assertExactJson([
            // @codingStandardsIgnoreLine
            'message' => '订单所属仓库与当前登录管理员的仓库不一致，禁止操作',
            'code' => 422,
        ]);
    }
    /**
     * 小包出库搜索失败 - 出库单状态不正确
     * @group OutboundOrders4
     */
    public function testOutboundOrdersSearchWithWrongStateFail()
    {
        $order = factory(OutboundOrder::class)->create([
            'warehouse_id' => $this->adminUser->default_warehouse,
        ]);
        // 发货地址
        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id
        ]);
        $this->adminSignIn()->get(
            route('admin.outbound-orders.search', [
                'query1' => $order->orderId,
                'query2' => $order->orderId,
                'query3' => $order->orderId,
            ])
        )->assertStatus(422)
        // @codingStandardsIgnoreLine
        ->assertSeeText('订单状态不正确，该订单状态为');
    }

    /**
     * 小包出库搜索失败 - tracking 校验失败
     * @group OutboundOrders4
     */
    public function testOutboundOrdersSearchWithWrongTrackingFail()
    {
        $order = factory(OutboundOrder::class)->create([
            'warehouse_id' => $this->adminUser->default_warehouse,
        ]);
        $order->changeState(OutboundOrder::STATE_SORTED);

        // 发货地址
        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id
        ]);
        $this->adminSignIn()->get(
            route('admin.outbound-orders.search', [
                'query1' => 'xxbbdsfsdfdsfsd32423',
            ])
        )->assertStatus(422)
        ->assertExactJson([
            // @codingStandardsIgnoreLine
            'message' => "Tracking 格式无效，仅支持: 'PAGM' 开头, 'GF' 开头, 'UUS' 开头, '1Z' 开头(18位), '420' 开头(30位), 或长度为 34, 22, 12 的纯数字。",
            'code' => 422,
        ]);
    }

    /**
     * 小包出库分批作废订单 - 成功
     * @group OutboundOrders
     */
    public function testOutboundOrdersSpreadBatchDeleteSuccess()
    {
        $order = factory(OutboundOrder::class)->create();
        $this->adminSignIn()->deleteJson(
            route('admin.outbound-orders.spread-batch-delete'),
            [
                'ids' => [$order->id],
                'queryState' => OutboundOrder::STATE_DRAFT
            ]
        )->assertStatus(200);
    }


    /**
     * 小包出库查看订单 - 成功
     * @group OutboundOrders
     */
    public function testOutboundOrdersShowSuccess()
    {
        $order = factory(OutboundOrder::class)->create();
        $commodity = factory(Commodity::class)->create([
            'user_id' => $order->user_id,
        ]);
        factory(OrderItem::class)->create([
            'orderable_id' => $order['id'],
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodity['id'],
            'count' => 1,
        ]);
        $address = factory(OrderAddress::class)->create([
            'orderable_id' => $order->id
        ]);
        $response = $this->adminSignIn()->get(
            route('admin.outbound-orders.show', ['outbound_order' => $order->id])
        );
        $response->assertStatus(200)
            ->assertSee($order->id)
            ->assertSee($address->id);
        $data = $response->json('data');
        // 断言有 ship_to 和 items
        $this->assertArrayHasKey('ship_to', $data);
        $this->assertArrayHasKey('items', $data);
        $this->assertArrayHasKey('commodity', $data['items'][0]);
    }

    /**
     * 小包出库完成分拣 - 成功
     * @group OutboundOrders
     */
    public function testOutboundOrderFinishSortSuccess()
    {
        $order = factory(OutboundOrder::class)->create();
        $order->state = OutboundOrder::STATE_SORTING;
        $order->save();

        $robotOrderJobTask = \factory(RobotOrderJobTask::class)->create([
            'orderable_id' => $order->id
        ]);
        $batchOutboundOrder = $robotOrderJobTask->job->batchOutboundOrder;
        $batchOutboundOrder->sort_with = OutboundOrderPickingBatch::SORT_WITH_ROBOT;
        $batchOutboundOrder->save();

        $response = $this->adminSignIn()->patch(
            route('admin.outbound-orders.finishSort', ['id' => $order->id])
        );

        $response->assertStatus(200);

        $order->refresh();
        $this->assertEquals(OutboundOrder::STATE_SORTED, $order->state);

        $robotOrderJobTask->refresh();
        $batchOutboundOrder->refresh();
        $this->assertEquals(RobotOrderJob::STATE_MANUAL_SORTED, $robotOrderJobTask->job->state);
        $this->assertEquals(true, $batchOutboundOrder->robot_completed);

        // 混合拣货
        $order = factory(OutboundOrder::class)->create();
        $order->state = OutboundOrder::STATE_SORTING;
        $order->save();

        $hybridPickingOrderJobTask = \factory(HybridPickingOrderJobTask::class)->create([
            'orderable_id' => $order->id
        ]);
        $batchOutboundOrder = $hybridPickingOrderJobTask->job->batchOutboundOrder;
        $batchOutboundOrder->sort_with = OutboundOrderPickingBatch::SORT_WITH_HYBRID;
        $batchOutboundOrder->save();

        $response = $this->adminSignIn()->patch(
            route('admin.outbound-orders.finishSort', ['id' => $order->id])
        );

        $response->assertStatus(200);

        $order->refresh();
        $this->assertEquals(OutboundOrder::STATE_SORTED, $order->state);

        $hybridPickingOrderJobTask->refresh();
        $batchOutboundOrder->refresh();
        $this->assertEquals(HybridPickingOrderJob::STATE_MANUAL_SORTED, $hybridPickingOrderJobTask->job->state);
        $this->assertEquals(true, $batchOutboundOrder->hybrid_completed);
    }

    /**
     * 小包出库完成分拣 - fail
     * @group OutboundOrders
     */
    public function testOutboundOrderFinishSortFail()
    {
        $order = factory(OutboundOrder::class)->create();
        $order->state = OutboundOrder::STATE_SORTED;
        $order->save();
        $response = $this->adminSignIn()->patch(
            route('admin.outbound-orders.finishSort', ['id' => $order->id])
        );

        $response->assertStatus(422);
        $response->assertExactJson([
            // @codingStandardsIgnoreLine
            'message' => '该订单已完成分拣，请勿重复操作',
            'code' => 0
        ]);
    }

    /**
     * 小包出库完成分拣 - 订单已作废 fail
     * @group OutboundOrders
     */
    public function testOutboundOrderFinishSortOrderDestroy()
    {
        $order = factory(OutboundOrder::class)->create();
        $order->state = OutboundOrder::STATE_SORTED;
        $order->save();
        $order->delete();
        $response = $this->adminSignIn()->patch(
            route('admin.outbound-orders.finishSort', ['id' => $order->id])
        );

        $response->assertStatus(422);
        $response->assertExactJson([
            // @codingStandardsIgnoreLine
            'message' => '未找到订单记录',
            'code' => 0
        ]);
    }

    /**
     * 小包出库作废订单 - 成功
     * @group OutboundOrders
     */
    public function testOutboundOrderDestroySuccess()
    {
        $order = factory(OutboundOrder::class)->create();
        $order->state = OutboundOrder::STATE_SORTING;
        $order->save();

        $robotOrderJobTask = \factory(RobotOrderJobTask::class)->create([
            'orderable_id' => $order->id
        ]);
        $robotOrderJobTask->job->state = RobotOrderJob::STATE_FAILED;
        $robotOrderJobTask->job->save();
        $batchOutboundOrder = $robotOrderJobTask->job->batchOutboundOrder;
        $batchOutboundOrder->sort_with = OutboundOrderPickingBatch::SORT_WITH_ROBOT;
        $batchOutboundOrder->save();

        $response = $this->adminSignIn()->delete(
            route('admin.outbound-orders.destroy', ['outbound_order' => $order->id])
        );

        $response->assertStatus(200);

        $order->refresh();
        $this->assertNotNull($order->deleted_at);

        $robotOrderJobTask->refresh();
        $this->assertEquals(RobotOrderJob::STATE_DESTROYED, $robotOrderJobTask->job->state);
        $batchOutboundOrder->refresh();
        $this->assertEquals(true, $batchOutboundOrder->robot_completed);

        // 有混合拣货作业的订单作废
        $order = factory(OutboundOrder::class)->create();
        $order->state = OutboundOrder::STATE_SORTING;
        $order->save();

        $hybridPickingOrderJobTask = \factory(HybridPickingOrderJobTask::class)->create([
            'orderable_id' => $order->id
        ]);
        $hybridPickingOrderJobTask->job->state = HybridPickingOrderJob::STATE_FAILED;
        $hybridPickingOrderJobTask->job->save();
        $batchOutboundOrder = $hybridPickingOrderJobTask->job->batchOutboundOrder;
        $batchOutboundOrder->sort_with = OutboundOrderPickingBatch::SORT_WITH_HYBRID;
        $batchOutboundOrder->save();

        $response = $this->adminSignIn()->delete(
            route('admin.outbound-orders.destroy', ['outbound_order' => $order->id])
        );

        $response->assertStatus(200);

        $order->refresh();
        $this->assertNotNull($order->deleted_at);

        $hybridPickingOrderJobTask->refresh();
        $this->assertEquals(HybridPickingOrderJob::STATE_DESTROYED, $hybridPickingOrderJobTask->job->state);
        $batchOutboundOrder->refresh();
        $this->assertEquals(true, $batchOutboundOrder->hybrid_completed);
    }


    /**
     * 小包出库查看列表 - 成功
     * @group OutboundOrders
     */
    public function testOutboundOrdersListSuccess()
    {
        $order = factory(OutboundOrder::class)->create([
            'warehouse_id' => 1,
        ]);
        $commodity = factory(Commodity::class)->create([
            'user_id' => $order->user_id,
        ]);
        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id
        ]);
        factory(OrderItem::class)->create([
            'orderable_id' => $order['id'],
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodity['id'],
            'count' => 1,
        ]);
        $response = $this->adminSignIn()->get(
            route('admin.outbound-orders.index')
        );
        $response->assertStatus(200);
        $data = $response->json('data.data.0');
        // 应当有 ship_to 和 items
        $this->assertArrayHasKey('ship_to', $data);
        $this->assertArrayHasKey('items', $data);
        $this->assertArrayHasKey('commodity', $data['items'][0]);
    }

    /**
     * 小包出库查看列表 - 导出 - 成功
     * @group OutboundOrders111
     * @group ExcelExport
     */
    public function testOutboundOrdersListExportSuccess()
    {
        $order = factory(OutboundOrder::class)->create([
            'warehouse_id' => 1,
        ]);
        $commodity = factory(Commodity::class)->create([
            'user_id' => $order->user_id,
        ]);
        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id
        ]);
        factory(OrderItem::class)->create([
            'orderable_id'   => $order['id'],
            'orderable_type' => OutboundOrder::class,
            'commodity_id'   => $commodity['id'],
            'count'          => 1,
        ]);
        $response = $this->adminSignIn()->get(
            route('admin.outbound-orders.index', ['exportExcel' => true])
        );
        $response->assertStatus(200);
        $responseContent = $response->getContent();
        $responseArray = json_decode($responseContent, true);
        $res = BackendTask::query()->where(['id' => $responseArray['data']['id']])->exists();
        $this->assertTrue($res);
        $taskId = $responseArray['data']['id'];
        // 插入到确认出库单 ID 表
        $response = $this->post('/async-excel-writer-task-data', [
            'taskId' => $taskId,
            'exportExcel' => true,
            'ids' => $order->id,
            'identifying' => 'AsyncTask',
            'AdminUserId' => $this->adminUser->id,
        ]);
        $response->assertStatus(200);
        // 检查数据是否正确
        $res = ExportOrder::query()->where('task_id', $taskId)
            ->first();
        $this->assertEquals($res->order_ids[0], $order->id);
        // 获取导出订单信息 - 成功
        $response = $this->get('/async-excel-writer-task-get-data?' . http_build_query([
                'taskId' => $taskId, 'exportExcel' => true,
                'identifying' => 'AsyncTask', 'getExportList' => true, 'AdminUserId' => $this->adminUser->id
            ]));
        $this->assertEquals(200, $response->getStatusCode());
        $responseContent = $response->getContent();
        $responseArray = json_decode($responseContent, true);

        $this->assertEquals(1, count($responseArray['data']));
        $this->assertEquals('continue', $responseArray['state']);
        //获取导出订单信息 - 获取完成 应该返回 end
        $response = $this->get('/async-excel-writer-task-get-data?' . http_build_query([
                'taskId' => $taskId, 'exportExcel' => true,
                'identifying' => 'AsyncTask', 'getExportList' => true, 'AdminUserId' => $this->adminUser->id
            ]));
        $this->assertEquals(200, $response->getStatusCode());
        $responseContent2 = $response->getContent();
        $responseArray2 = json_decode($responseContent2, true);
        $this->assertEquals('end', $responseArray2['state']);
    }

    /**
     * 小包出库搜索 - 条码已修改 - 成功
     * @group OutboundOrders2
     */
    public function testOutboundOrdersSearchBarCodeChangedSuccess()
    {
        $order = factory(OutboundOrder::class)->create([
            'warehouse_id' => $this->adminUser->default_warehouse,
        ]);
        // 发货地址
        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id
        ]);
        $commodity = factory(Commodity::class)->create();

        // 创建一个合并计划
//        $plan = factory(CommodityPlan::class)->create([
//            'plan_type' => 'merge',
//            'user_id' => $commodity->user_id,
//            'from_commodity_id' => $commodity->id,
//            'state' => 'processed',
//        ]);

        factory(OrderItem::class)->create([
            'orderable_id' => $order->id,
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodity->id,
            'count' => 1,
        ]);
        $order->changeState(OutboundOrder::STATE_SORTED);
        $response = $this->adminSignIn()->get(
            route('admin.outbound-orders.search', [
                'query1' => $order->orderId,
                'query2' => $order->orderId,
                'query3' => $order->orderId,
            ])
        );
        $response->assertOk();
        $data = $response->json();
        $this->assertEquals($data['data']['width'], $order->width);
        $this->assertEquals($data['data']['length'], $order->length);
        $this->assertEquals($data['data']['height'], $order->height);
        $this->assertArrayHasKey('ship_to', $data['data']);

//        $response->assertSee($plan->from_barCode);
//        $response->assertSee($plan->from_SKU);
//        $response->assertSee('old_barCode');
//        $response->assertSee('old_SKU');
    }
    /**
     * Temu订单删除
     * @group Temu
     */
    public function testTemuOrderDeleteSuccess()
    {
        Queue::fake();
        $orderList = factory(TemuQueryCustomerLabelBatchOrderList::class)->create(['user_id' => 80000]);
        $bulkOrder = factory(OutboundOrder::class)->create([
            'user_id' => 80000,
            'order_type' => OutboundOrder::TYPE_CUSTOMER_LABEL,
        ]);
        $orderList->bulk_outbound_order_id = $bulkOrder->id;
        $orderList->save();

        $this->adminSignIn()->delete(
            route('admin.outbound-orders.destroy', ['outbound_order' => $bulkOrder->id])
        )->assertOk();
        Queue::assertPushedOn('temu:bulk-order-admin-delete-status', CustomerLabelOrderDeleteStatus::class);

        $orderList = factory(TemuQueryBatchOrderList::class)->create(['user_id' => 80000]);
        $outboundOrder = factory(OutboundOrder::class)->create([
            'user_id' => 80000,
            'order_type' => OutboundOrder::TYPE_OUTBOUND_ORDER,
        ]);
        $orderList->outbound_order_id = $outboundOrder->id;
        $orderList->save();

        $this->adminSignIn()->delete(
            route('admin.outbound-orders.destroy', ['outbound_order' => $outboundOrder->id])
        )->assertOk();
        Queue::assertPushedOn('temu:order-admin-delete-status', OrderDeleteStatus::class);
    }

    /**
     * Tk订单删除
     * @group Tiktok
     */
    public function testTiktokOrderDeleteSuccess()
    {
        Queue::fake();
        $bulkOrder = factory(OutboundOrder::class)->create([
            'user_id' => 80000,
            'order_type' => OutboundOrder::TYPE_CUSTOMER_LABEL,
        ]);
        $tkOrder = factory(TkOriginalOrder::class)->create(['user_id' => 80000, 'split_or_combine_tag' => TkOriginalOrder::NORMAL_TAG]);
        factory(TkOrderOutboundOrderMap::class)->create([
            'user_id'              => 80000,
            'tk_original_order_id' => $tkOrder->id,
            'tk_order_id'          => $tkOrder->tk_order_id,
            'outbound_order_id'    => $bulkOrder->id,
        ]);

        $this->adminSignIn()->delete(
            route('admin.outbound-orders.destroy', ['outbound_order' => $bulkOrder->id])
        )->assertOk();
        Queue::assertPushedOn('tiktok:bulk-order-request-cancel', CustomerLabelOrderRequestCancel::class);

        $outboundOrder = factory(OutboundOrder::class)->create([
            'user_id' => 80000,
            'order_type' => OutboundOrder::TYPE_OUTBOUND_ORDER,
        ]);
        $tkOrder = factory(TkOriginalOrder::class)->create(['user_id' => 80000, 'split_or_combine_tag' => TkOriginalOrder::NORMAL_TAG]);
        factory(TkOrderOutboundOrderMap::class)->create([
            'user_id'              => 80000,
            'tk_original_order_id' => $tkOrder->id,
            'tk_order_id'          => $tkOrder->tk_order_id,
            'outbound_order_id'    => $outboundOrder->id,
        ]);

        $this->adminSignIn()->delete(
            route('admin.outbound-orders.destroy', ['outbound_order' => $outboundOrder->id])
        )->assertOk();
        Queue::assertPushedOn('tiktok:order-request-cancel', OrderRequestCancel::class);
    }

    /**
     * 小包出库查看列表 - 成功 - 按用户筛选
     * @group OutboundOrders
     */
    public function testOutboundOrdersListFilterByUserSuccess()
    {
        // 使用反射修改运行状态
        $app = app();
        $reflection = new \ReflectionProperty($app, 'isRunningInConsole');
        $reflection->setAccessible(true);
        $originalValue = $reflection->getValue($app);
        $reflection->setValue($app, false);

        // 使用普通管理员
        $adminUser = AdminUser::query()->find(2);
        $warehouseId = $adminUser->default_warehouse;
        $user = User::query()->find(80000);
        $userId = $user->id;

        $order = factory(OutboundOrder::class)->create([
            'warehouse_id' => $warehouseId,
            'user_id' => $userId,
        ]);
        $commodity = factory(Commodity::class)->create([
            'user_id' => $userId,
        ]);
        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id
        ]);
        factory(OrderItem::class)->create([
            'orderable_id' => $order['id'],
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodity['id'],
            'count' => 1,
        ]);

        // 给管理员分配角色
        Enforcer::addRoleForUser((string)$adminUser->id, 'r_' . $adminUser->role_id);

        // 给管理员分配出库单列表权限
        Enforcer::addPermissionForUser(
            'r_' . $adminUser->role_id,
            (string)$warehouseId,
            'admin.outbound-orders.index',
            'r.admin_rule.password_verify == 1',
            'allow'
        );

        $response = $this->adminSignIn($adminUser)->get(
            route('admin.outbound-orders.index')
        );
        $response->assertStatus(200);
        $data = $response->json('data.data.0');
        // 应当有 ship_to 和 items
        $this->assertArrayHasKey('ship_to', $data);
        $this->assertArrayHasKey('items', $data);
        $this->assertArrayHasKey('commodity', $data['items'][0]);

        // 给管理员分配「启用客户归属」的权限
        Enforcer::addPermissionForUser(
            'r_' . $adminUser->role_id,
            (string)$warehouseId,
            'admin.data-scope.filter-by-user',
            'r.admin_rule.password_verify == 1',
            'allow'
        );

        $response = $this->adminSignIn($adminUser)->get(
            route('admin.outbound-orders.index')
        );
        $response->assertStatus(200);
        $this->assertEquals(0, $response->json('data.total'));

        // 分配客户到管理员，预期能查到订单
        $user->admin_user_id = $adminUser->id;
        $user->save();

        $response = $this->adminSignIn($adminUser)->get(
            route('admin.outbound-orders.index')
        );
        $response->assertStatus(200);
        $data = $response->json('data.data.0');
        // 应当有 ship_to 和 items
        $this->assertArrayHasKey('ship_to', $data);
        $this->assertArrayHasKey('items', $data);
        $this->assertArrayHasKey('commodity', $data['items'][0]);

        // 恢复原始值
        $reflection->setValue($app, $originalValue);
    }

        /**
     * @test
     * @group feature/unit-demo
     * 测试没有批次ID传入的情况
     */
    public function testPrintLabelsNoIdFound()
    {
        putenv("KAFKA_ENABLE=true");

        $this->adminSignIn()->get(
            route("admin.outbound-orders.print-labels", ['ids' => ''])
        )->assertStatus(422)->assertSeeText('no ids found');
    }

    /**
     * @test
     * @group feature/unit-demo
     * 测试没有批次ID传入的情况
     */
    public function testPrintLabelsNoOrderFound()
    {
        putenv("KAFKA_ENABLE=true");

        $this->adminSignIn()->get(
            route("admin.outbound-orders.print-labels", ['ids' => '123'])
        )->assertStatus(422)->assertSeeText('no orders found');
    }

    /**
     * @test
     * @group feature/unit-demo
     * 测试没有批次ID传入的情况
     */
    public function testPrintLabelsQueue()
    {
        Queue::fake();
        putenv("KAFKA_ENABLE=true");

        $this->mockUserPanel([]);

        $bulkOutboundOrder = factory(OutboundOrder::class)->create([
            'order_type' => OutboundOrder::TYPE_BILL_TO_THIRD,
            'label_image_url' => 'http://baidu.com/label-of-pdfs',
        ]);

        $this->adminSignIn()->get(route("admin.outbound-orders.print-labels", [
            'ids' => $bulkOutboundOrder->id,
        ]))->assertStatus(200);

        Queue::assertPushedOn('file-service', AdminBulkOutboundOrderPrintLabels::class);

        $taskHash = hash('sha256', BTaskAdminBulkOutboundOrderPrintLabels::TYPE . $bulkOutboundOrder->id);
        //检查是否存在同批次的后台任务
        $baskendTaskQuery = BackendTask::query();
        $baskendTaskQuery->whereJsonContains('params', ['taskHash' => $taskHash]);

        $taskCount = $baskendTaskQuery->count();
        $task = $baskendTaskQuery->first();

        $this->assertEquals(1, $taskCount);
        $this->assertNotNull($task->started_at);

        // 测试不重试
        $params = array_merge($task->params, [
            'progress' => [
                'result' => 0,
            ],
        ]);

        $task->params = $params;
        $task->status = BackendTask::STATUS_ENDED;
        $task->save();

        $response = $this->adminSignIn()->get(
            route("admin.outbound-orders.print-labels", ['ids' => $bulkOutboundOrder->id])
        )->assertStatus(200);
        $response->assertSeeText('进度0%');

        //测试强制重试
        $task->status = BackendTask::STATUS_ENDED;
        $task->save();

        $this->adminSignIn()->get(
            route("admin.outbound-orders.print-labels", ['ids' => $bulkOutboundOrder->id, 'retry' => $task->id])
        )->assertStatus(200);

        $baskendTaskQuery = BackendTask::query();
        $oldTask = $baskendTaskQuery->find($task->id);

        $this->assertNull($oldTask);
    }

    /**
     * 测试找不到订单
     * @test
     * @group feature/admin
     */
    public function testGetLabelsNoOrderFound()
    {
        putenv("KAFKA_ENABLE=true");

        $this->adminSignIn()->get(
            route("admin.outbound-orders.get-labels", ['id' => 1])
        )->assertStatus(422)->assertSeeText('\u672a\u627e\u5230\u8ba2\u5355\u8bb0\u5f55');// 未找到订单记录
    }

    /**
     * 测试找不到Label
     * @test
     * @group feature/admin
     */
    public function testGetLabelsNoLabelsFound()
    {
        putenv("KAFKA_ENABLE=true");

        $this->mockUserPanel([]);

        $bulkOutboundOrder = factory(OutboundOrder::class)->create([
            'order_type' => OutboundOrder::TYPE_CUSTOMER_LABEL,
        ]);

        $response = $this->adminSignIn()->get(
            route("admin.outbound-orders.get-labels", ['id' => $bulkOutboundOrder->id])
        );
        $response->assertStatus(422)->assertSeeText('no labels found');
    }

    /**
     * 测试找不到Label
     * @test
     * @group feature/admin
     */
    public function testGetLabelsQueue()
    {
        Queue::fake();
        putenv("KAFKA_ENABLE=true");

        $this->mockUserPanel([]);

        $bulkOutboundOrder = factory(OutboundOrder::class)->create([
            'order_type' =>  OutboundOrder::TYPE_BILL_TO_THIRD,
            'label_image_url' => 'http://baidu.com/label-of-pdfs',
        ]);

        $testResponse = $this->adminSignIn()->get(
            route("admin.outbound-orders.get-labels", ['id' => $bulkOutboundOrder->id])
        );
        $testResponse->assertStatus(200);
        Queue::assertPushedOn('file-service', AdminBulkOutboundOrderGetLabels::class);

        $taskHash = hash('sha256', BTaskAdminBulkOutboundOrderGetLabels::TYPE . $bulkOutboundOrder->label_image_url);
        //检查是否存在同批次的后台任务
        $baskendTaskQuery = BackendTask::query();
        $baskendTaskQuery->whereJsonContains('params', ['taskHash' => $taskHash]);

        $taskCount = $baskendTaskQuery->count();
        $task = $baskendTaskQuery->first();

        $this->assertEquals(1, $taskCount);
        $this->assertNotNull($task->started_at);

        //测试强制重试
        $task->status = BackendTask::STATUS_ENDED;
        $task->save();

        $this->adminSignIn()->get(
            route("admin.outbound-orders.get-labels", ['id' => $bulkOutboundOrder->id, 'retry' => $task->id])
        )->assertStatus(200);

        $baskendTaskQuery = BackendTask::query();
        $oldTask = $baskendTaskQuery->find($task->id);

        $this->assertNull($oldTask);
    }

    public function testConcurrency()
    {
        Queue::fake();
        putenv("KAFKA_ENABLE=true");

        $this->mockUserPanel([]);
        $concurrency = BTaskAdminBulkOutboundOrderPrintLabels::$concurrency;
        for ($i = 0; $i <= $concurrency; $i++) {
            $bulkOutboundOrder = factory(OutboundOrder::class)->create([
                'order_type' => OutboundOrder::TYPE_BILL_TO_THIRD,
                'label_image_url' => 'http://baidu.com/label-of-pdfs',
            ]);
            $response =  $this->adminSignIn()->get(
                route("admin.outbound-orders.print-labels", ['ids' => $bulkOutboundOrder->id])
            );
        }
        $response->assertStatus(200)
            ->assertSeeText('已有' . $concurrency . '个同类型任务在进行中，已达上限，请稍后再试');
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
        Redis::del(OutboundOrder::IMPORT_ING_ID_LIST_REDIS_KEY);
        // 创建一个出库单
        $outboundOrder = factory(OutboundOrder::class)->create([
            'warehouse_id' => $this->adminUser->default_warehouse,
        ]);
        // 这个时候查询是应该有这一条记录的
        $response = $this->adminSignIn()->get(
            route('admin.outbound-orders.index', [
                'query1' => $outboundOrder->orderId,
            ])
        );
        $response->assertStatus(200)
            ->assertJson([
                'data' => [
                    'total' => 1,
                ],
            ]);

        // 设置出库单的导入状态为导入中
        $outboundOrder->import_status = ExcelReader::$importStatusIng;
        $outboundOrder->save();

        // 查询入库单应该是不存在该条记录的
        $response = $this->adminSignIn()->get(
            route('admin.outbound-orders.index', [
                'query1' => $outboundOrder->orderId,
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
        // 创建一个出库单
        $outboundOrder = factory(OutboundOrder::class)->create([
            'warehouse_id' => $this->adminUser->default_warehouse,
        ]);
        // 这个时候查询是应该有这一条记录的
        $response = $this->adminSignIn()->get(
            route('admin.outbound-orders.index', [
                'query1' => $outboundOrder->orderId,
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
        $redis->lpush($outboundOrder::IMPORT_ING_ID_LIST_REDIS_KEY, $outboundOrder->id);

        // 获取列表应该不存在该条记录的
        $response = $this->adminSignIn()->get(
            route('admin.outbound-orders.index', [
                'query1' => $outboundOrder->orderId,
            ])
        );
        $response->assertStatus(200)
            ->assertJson([
                'data' => [
                    'total' => 0,
                ],
            ]);

        // 移除缓存 应该是 1
        $redis->lrem($outboundOrder::IMPORT_ING_ID_LIST_REDIS_KEY, 0, $outboundOrder->id);

        // 获取列表应该不存在该条记录的
        $response = $this->adminSignIn()->get(
            route('admin.outbound-orders.index', [
                'query1' => $outboundOrder->orderId,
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
