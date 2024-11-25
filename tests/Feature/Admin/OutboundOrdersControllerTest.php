<?php

namespace Tests\Feature\Admin;

use App\BackendTask;
use App\OutboundOrderPickingBatch;
use App\Commodity;
use App\CommodityPlan;
use App\Models\RobotOrderJob;
use App\Models\RobotOrderJobTask;
use App\OrderAddress;
use App\OrderItem;
use App\OutboundOrder;
use App\Services\AsyncTask\ExcelWriter\OutboundOrdersExcelWriter;
use Tests\Traits\SignIn;
use Tests\FeatureTestCase;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;

class OutboundOrdersControllerTest extends FeatureTestCase
{
    use WithFaker;
    use SignIn;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
    }
    /**
     * 小包出库搜索 - 成功
     * @group OutboundOrders3
     */
    public function testOutboundOrdersSearchSuccess()
    {
        $order = factory(OutboundOrder::class)->create();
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
    }
    /**
     * 小包出库搜索失败 - 出库单状态不正确
     * @group OutboundOrders4
     */
    public function testOutboundOrdersSearchWithWrongStateFail()
    {
        $order = factory(OutboundOrder::class)->create();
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
        ->assertSeeText('订单状态不正确，该订单状态为');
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
            'message' => 'Order not found.',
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
     * @group OutboundOrders11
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
    }

    /**
     * 小包出库搜索 - 条码已修改 - 成功
     * @group OutboundOrders2
     */
    public function testOutboundOrdersSearchBarCodeChangedSuccess()
    {
        $order = factory(OutboundOrder::class)->create();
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
}
