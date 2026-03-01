<?php

namespace Tests\Unit\Services\Business\OutboundOrder\Scan\Logic;

use App\Commodity;
use App\Exceptions\LogicException;
use App\Helper;
use App\OrderItem;
use App\OutboundOrder;
use App\Services\Business\OutboundOrder\Scan\ScanOutboundOrderService;
use Tests\TestCase;

class ScanOutboundOrderServiceTest extends TestCase
{
    public function testRunSuccess()
    {
        [$order, $commodity] = $this->createOrderForScan();

        $service = ScanOutboundOrderService::getService('scan_outbound_order', [
            'id' => $order->id,
            'actual_weight' => 2.5,
            'order_items' => [
                [
                    'barcode' => $commodity->barCode,
                    'count' => 2,
                ],
            ],
        ]);

        $result = $service->handle();

        $order = $order->refresh();
        $this->assertSame($order->id, $result->id);
        $this->assertSame(OutboundOrder::STATE_UNCHARGED, $order->state);
        $this->assertEquals(2.5, $order->actual_weight);
        $this->assertSame(0, $order->package_id);
        $this->assertEquals(0, $order->packing_charge);
        $this->assertNull($order->actual_length);
        $this->assertNull($order->actual_width);
        $this->assertNull($order->actual_height);
        $this->assertSame('cm', $order->dimension_unit);
        $this->assertNotNull($order->scan_order_at);
    }

    public function testRunWhenTransferOrder()
    {
        [$order, $commodity] = $this->createOrderForScan([
            'order_type' => OutboundOrder::TYPE_TRANSFER,
        ]);

        $service = ScanOutboundOrderService::getService('scan_outbound_order', [
            'id' => $order->id,
            'order_items' => [
                [
                    'barcode' => $commodity->barCode,
                    'count' => 2,
                ],
            ],
        ]);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage(Helper::trans('scan-order.update.invalid-order-type'));

        $service->handle();
    }

    public function testRunWhenMissingScanItems()
    {
        [$order] = $this->createOrderForScan();

        $service = ScanOutboundOrderService::getService('scan_outbound_order', [
            'id' => $order->id,
        ]);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage(Helper::trans('outbound.validate.no-scan-items'));

        $service->handle();
    }

    private function createOrderForScan(array $orderOverrides = []): array
    {
        $warehouseId = 1;
        $barcode = 'TESTBARCODE001';

        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
            'barCode' => $barcode,
        ]);

        $order = factory(OutboundOrder::class)->create([
            'user_id' => $this->user->id,
            'warehouse_id' => $warehouseId,
            'order_type' => OutboundOrder::TYPE_CUSTOMER_LABEL,
            'shipping_channel_key' => null,
            'package_type' => null,
        ]);

        $order->state = OutboundOrder::STATE_SORTED;
        $order->price_table = [
            'sum' => 10,
            'items' => [],
        ];

        foreach ($orderOverrides as $key => $value) {
            $order->{$key} = $value;
        }

        $order->save();

        factory(OrderItem::class)->create([
            'orderable_id' => $order->id,
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodity->id,
            'count' => 2,
            'lock_status' => OrderItem::SKU_SUFFINCIENCY,
        ]);

        return [$order, $commodity];
    }
}
