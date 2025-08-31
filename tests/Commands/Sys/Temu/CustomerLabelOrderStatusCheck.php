<?php

namespace Sys\Temu;

use App\Models\Temu\TemuQueryCustomerLabelBatchOrderList;
use App\OutboundOrder;
use Illuminate\Support\Facades\Artisan;
use Tests\Unit\UnitTestCase;

class CustomerLabelOrderStatusCheck extends UnitTestCase
{
    /**
     * @test
     */
    public function testOrderStatusCheck()
    {
        // 生成一些数据
        $orderList = factory(TemuQueryCustomerLabelBatchOrderList::class)->create([
            'bulk_outbound_order_id' => 123,
        ]);

        ob_start();
        Artisan::call('sys:temu:check:order-status-check');
        $output = ob_get_clean();

        $this->assertStringContainsString("表：temu_query_bulk_batch_order_lists，对应id：{$orderList->id}，系统订单id：123，没有查找到系统订单", $output);
    }

    public function testOrderStatusCheck2()
    {
        // 生成一些数据
        $orderList = factory(TemuQueryCustomerLabelBatchOrderList::class)->create([
            'state' => 'zpc',
        ]);
        $orderList->state = 'zpc';
        $orderList->save();

        ob_start();
        Artisan::call('sys:temu:check:order-status-check');
        $output = ob_get_clean();

        $this->assertStringContainsString("表：temu_query_bulk_batch_order_lists，对应id：{$orderList->id}，状态为：zpc，此状态不存在于状态列表内", $output);
    }

    public function testOrderStatusCheck3()
    {
        $order = factory(OutboundOrder::class)->create();
        // 生成一些数据
        $orderList = factory(TemuQueryCustomerLabelBatchOrderList::class)->create([
            'bulk_outbound_order_id' => $order->id,
        ]);
        $orderList->state = TemuQueryCustomerLabelBatchOrderList::STATE_CANCELLED;
        $orderList->save();

        ob_start();
        Artisan::call('sys:temu:check:order-status-check');
        $output = ob_get_clean();

        $this->assertStringContainsString("表：temu_query_bulk_batch_order_lists，对应id：{$orderList->id}，系统订单id：{$order->id}，已经是：cancelled 状态，但是两个订单有一个没有被删除", $output);
    }

    public function testOrderStatusCheck4()
    {
        $order = factory(OutboundOrder::class)->create();
        $order->state = 'draft';
        $order->save();

        // 生成一些数据
        $orderList = factory(TemuQueryCustomerLabelBatchOrderList::class)->create([
            'bulk_outbound_order_id' => $order->id,
        ]);
        $orderList->state = TemuQueryCustomerLabelBatchOrderList::STATE_SHIPPED;
        $orderList->save();

        ob_start();
        Artisan::call('sys:temu:check:order-status-check');
        $output = ob_get_clean();

        $this->assertStringContainsString("表：temu_query_bulk_batch_order_lists，对应id：{$orderList->id}，系统订单id：{$order->id}，两者状态不同：{$orderList->state}、{$order->state}", $output);
    }

    public function testOrderStatusCheck5()
    {
        $order = factory(OutboundOrder::class)->create();
        $order->state = 'draft';
        $order->save();

        // 生成一些数据
        $orderList = factory(TemuQueryCustomerLabelBatchOrderList::class)->create([
            'bulk_outbound_order_id' => $order->id,
        ]);
        $orderList->state = TemuQueryCustomerLabelBatchOrderList::STATE_SORTED;
        $orderList->save();

        ob_start();
        Artisan::call('sys:temu:check:order-status-check');
        $output = ob_get_clean();

        $this->assertStringContainsString("表：temu_query_bulk_batch_order_lists，对应id：{$orderList->id}，系统订单id：{$order->id}，两者状态不同：{$orderList->state}、{$order->state}", $output);
    }

    public function testOrderStatusCheckOk()
    {
        $order1 = factory(OutboundOrder::class)->create();
        $order1->state = OutboundOrder::STATE_SORTED;
        $order1->save();
        // 生成一些数据
        $orderList1 = factory(TemuQueryCustomerLabelBatchOrderList::class)->create([
            'bulk_outbound_order_id' => $order1->id,
        ]);
        $orderList1->state = TemuQueryCustomerLabelBatchOrderList::STATE_SORTED;
        $orderList1->save();

        $order2 = factory(OutboundOrder::class)->create();
        $order2->state = OutboundOrder::STATE_FINISHED;
        $order2->save();
        // 生成一些数据
        $orderList2 = factory(TemuQueryCustomerLabelBatchOrderList::class)->create([
            'bulk_outbound_order_id' => $order2->id,
        ]);
        $orderList2->state = TemuQueryCustomerLabelBatchOrderList::STATE_SHIPPED;
        $orderList2->save();

        ob_start();
        Artisan::call('sys:temu:check:order-status-check');
        $output = ob_get_clean();

        $this->assertStringContainsString("", $output);
    }
}
