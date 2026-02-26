<?php

namespace Tests\Unit\Services\Business\OutboundOrder\Sorting\Logic;

use App\Commodity;
use App\Exceptions\LogicException;
use App\Helper;
use App\OrderItem;
use App\OutboundOrder;
use App\OutboundOrderPickingBatch;
use App\Services\Business\OutboundOrder\Sorting\SortingOutboundOrderService;
use App\Warehouse;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class CreateSortingBatchServiceTest extends TestCase
{
    public function testRunSuccess()
    {
        $order = $this->createOrderForSorting();

        $service = SortingOutboundOrderService::getService('create_sorting_batch', [
            'ids' => [$order->id],
            'sortWith' => OutboundOrderPickingBatch::SORT_WITH_MANUAL,
        ]);

        $batch = $service->handle();

        $order = $order->refresh();
        $this->assertSame(OutboundOrderPickingBatch::SORT_WITH_MANUAL, $batch->sort_with);
        $this->assertEquals($batch->id, $order->batch_id);
        $this->assertSame(OutboundOrder::STATE_SORTING, $order->state);
    }

    public function testRunSuccessRobot()
    {
        $order = $this->createOrderForSorting([
            'pick_failed_at' => null,
        ]);

        $service = SortingOutboundOrderService::getService('create_sorting_batch', [
            'ids' => [$order->id],
            'sortWith' => OutboundOrderPickingBatch::SORT_WITH_ROBOT,
        ]);

        $batch = $service->handle();

        $order = $order->refresh();
        $this->assertSame(OutboundOrderPickingBatch::SORT_WITH_ROBOT, $batch->sort_with);
        $this->assertEquals($batch->id, $order->batch_id);
        $this->assertSame(OutboundOrder::STATE_SORTING, $order->state);
    }

    public function testRunSuccessHybrid()
    {
        Queue::fake();

        $order = $this->createOrderForSorting();

        $service = SortingOutboundOrderService::getService('create_sorting_batch', [
            'ids' => [$order->id],
            'sortWith' => OutboundOrderPickingBatch::SORT_WITH_HYBRID,
            'admin_id' => 1,
        ]);

        $batch = $service->handle();

        $order = $order->refresh();
        $this->assertSame(OutboundOrderPickingBatch::SORT_WITH_HYBRID, $batch->sort_with);
        $this->assertEquals($batch->id, $order->batch_id);
        $this->assertSame(OutboundOrder::STATE_SORTING, $order->state);
    }

    public function testRunWhenOrderNotWaitingForSort()
    {
        $order = $this->createOrderForSorting([
            'state' => OutboundOrder::STATE_SORTED,
        ]);

        $service = SortingOutboundOrderService::getService('create_sorting_batch', [
            'ids' => [$order->id],
            'sortWith' => OutboundOrderPickingBatch::SORT_WITH_MANUAL,
        ]);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage(Helper::trans('batch-outbound-orders.store.invalid-state', [
            'order_id' => $order->orderId,
        ]));

        $service->handle();
    }

    public function tesRunWhenTransferOrder()
    {
        $order = $this->createOrderForSorting([
            'order_type' => OutboundOrder::TYPE_TRANSFER,
        ]);

        $service = SortingOutboundOrderService::getService('create_sorting_batch', [
            'ids' => [$order->id],
            'sortWith' => OutboundOrderPickingBatch::SORT_WITH_MANUAL,
        ]);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage(Helper::trans('batch-outbound-orders.store.transfer-not-allowed', [
            'order_id' => $order->orderId,
        ]));

        $service->handle();
    }

    private function createOrderForSorting(array $orderOverrides = []): OutboundOrder
    {
        $warehouseId = 1;
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);

        $this->commodityWarehouseCreateOrUpdate([
            'commodity_id' => $commodity->id,
            'warehouse_id' => $warehouseId,
            'storage_area' => Warehouse::AREA_RACK,
            'total_mounted_count' => 100,
            'sorting_count' => 0,
        ]);

        $order = factory(OutboundOrder::class)->create([
            'user_id' => $this->user->id,
            'warehouse_id' => $warehouseId,
            'order_type' => OutboundOrder::TYPE_OUTBOUND_ORDER,
            'tracking_no' => 'TEST123',
            'shipping_channel_key' => 'FedEx_GRD_LARGE',
            'label_image_url' => null,
        ]);
        $order->state = OutboundOrder::STATE_WAITING_FOR_SORT;
        $order->stock_sufficiency = true;
        foreach ($orderOverrides as $key => $value) {
            $order->{$key} = $value;
        }
        $order->save();

        factory(OrderItem::class)->create([
            'orderable_id' => $order->id,
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodity->id,
            'count' => 1,
            'lock_status' => OrderItem::SKU_SUFFINCIENCY,
        ]);

        return $order;
    }
}
