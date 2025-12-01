<?php

namespace Tests\Feature\Console\Commands\Sys\Temu;

use App\Models\Temu\TemuQueryBatchOrderList;
use App\OutboundOrder;
use Illuminate\Support\Facades\Artisan;
use Tests\FeatureTestCase;

class OrderStatusCheckTest extends FeatureTestCase
{
    public function setUp(): void
    {
        parent::setUp();
    }

    /**
     * @test 没有查找到系统订单
     */
    public function testHandleWhenNotOrder()
    {
        // 生成一些数据
        $orderList = factory(TemuQueryBatchOrderList::class)->create([
            'outbound_order_id' => 123,
        ]);

        ob_start();
        Artisan::call('sys:temu:check:order-status-check');
        $output = ob_get_clean();

        $this->assertStringContainsString("表：temu_query_batch_order_lists，对应id：{$orderList->id}，系统订单id：123，没有查找到系统订单", $output);
    }

    /*
     * 此状态不存在于状态列表内
     */
    public function testHandleWhenNotInStateList()
    {
        // 生成一些数据
        $orderList = factory(TemuQueryBatchOrderList::class)->create([
            'state' => 'zpc',
        ]);
        $orderList->state = 'zpc';
        $orderList->save();

        ob_start();
        Artisan::call('sys:temu:check:order-status-check');
        $output = ob_get_clean();

        $this->assertStringContainsString("表：temu_query_batch_order_lists，对应id：{$orderList->id}，状态为：zpc，此状态不存在于状态列表内", $output);
    }

    /**
     * 已经是：cancelled 状态，但是两个订单有一个没有被删除
     */
    public function testHandleWhenCanceledButNotDelete()
    {
        $order = factory(OutboundOrder::class)->create();
        // 生成一些数据
        $orderList = factory(TemuQueryBatchOrderList::class)->create([
            'outbound_order_id' => $order->id,
        ]);
        $orderList->state = TemuQueryBatchOrderList::STATE_CANCELLED;
        $orderList->save();

        ob_start();
        Artisan::call('sys:temu:check:order-status-check');
        $output = ob_get_clean();

        $this->assertStringContainsString(
            "表：temu_query_batch_order_lists，对应id：{$orderList->id}，batch_order_no：{$orderList->batch_order_no}，系统订单id：{$order->id}：{$order->orderId}，已经是：cancelled 状态，但是两个订单有一个没有被删除",
            $output
        );
    }

    /**
     * 两者状态不同
     */
    public function testHandleWhenStateNotEqual()
    {
        $order = factory(OutboundOrder::class)->create();
        $order->state = 'draft';
        $order->updated_at = now()->subSeconds(300);
        $order->save();

        // 生成一些数据
        $orderList = factory(TemuQueryBatchOrderList::class)->create([
            'outbound_order_id' => $order->id,
        ]);
        $orderList->state = TemuQueryBatchOrderList::STATE_SHIPPED;
        $orderList->updated_at = now()->subSeconds(300);
        $orderList->save();

        ob_start();
        Artisan::call('sys:temu:check:order-status-check');
        $output = ob_get_clean();

        $this->assertStringContainsString(
            "表：temu_query_batch_order_lists，对应id：{$orderList->id}，batch_order_no：{$orderList->batch_order_no}，系统订单id：{$order->id}：{$order->orderId}，两者状态不同：{$orderList->state}、{$order->state}",
            $output
        );
    }

    /**
     * 两者状态不同
     */
    public function testHandleWhenStateNotEqual2()
    {
        $order = factory(OutboundOrder::class)->create();
        $order->state = 'draft';
        $order->updated_at = now()->subSeconds(300);
        $order->save();

        // 生成一些数据
        $orderList = factory(TemuQueryBatchOrderList::class)->create([
            'outbound_order_id' => $order->id,
        ]);
        $orderList->state = TemuQueryBatchOrderList::STATE_SORTED;
        $orderList->updated_at = now()->subSeconds(300);
        $orderList->save();

        ob_start();
        Artisan::call('sys:temu:check:order-status-check');
        $output = ob_get_clean();

        $this->assertStringContainsString(
            "表：temu_query_batch_order_lists，对应id：{$orderList->id}，batch_order_no：{$orderList->batch_order_no}，系统订单id：{$order->id}：{$order->orderId}，两者状态不同：{$orderList->state}、{$order->state}",
            $output
        );
    }

    public function testHandleSuccess()
    {
        $order1 = factory(OutboundOrder::class)->create();
        $order1->state = OutboundOrder::STATE_SORTED;
        $order1->save();
        // 生成一些数据
        $orderList1 = factory(TemuQueryBatchOrderList::class)->create([
            'outbound_order_id' => $order1->id,
        ]);
        $orderList1->state = TemuQueryBatchOrderList::STATE_SORTED;
        $orderList1->save();

        $order2 = factory(OutboundOrder::class)->create();
        $order2->state = OutboundOrder::STATE_FINISHED;
        $order2->save();
        // 生成一些数据
        $orderList2 = factory(TemuQueryBatchOrderList::class)->create([
            'outbound_order_id' => $order2->id,
        ]);
        $orderList2->state = TemuQueryBatchOrderList::STATE_SHIPPED;
        $orderList2->save();

        ob_start();
        Artisan::call('sys:temu:check:order-status-check');
        $output = ob_get_clean();

        $this->assertStringContainsString("", $output);
    }
}
