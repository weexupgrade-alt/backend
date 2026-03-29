<?php

namespace Tests\Unit\Services\Business\InboundOrder\Print\Logic;

use App\Commodity;
use App\InboundOrder;
use App\InboundOrderBox;
use App\InboundOrderBoxItem;
use App\Services\Business\InboundOrder\Print\PrintService;
use Tests\TestCase;

class AdminPrintServiceTest extends TestCase
{
    public function testRunSuccess()
    {
        $commodity = factory(Commodity::class)->create();
        $inboundOrder = factory(InboundOrder::class)->create([
            'warehouse_id' => 1,
        ]);
        $box = factory(InboundOrderBox::class)->create([
            'entry_id' => $inboundOrder->id,
        ]);
        $boxItem = factory(InboundOrderBoxItem::class)->create([
            'box_id' => $box->id,
            'commodity_id' => $commodity->id,
        ]);

        $query = \App\InboundOrder::query();

        $data = [
            'id' => $inboundOrder->id,
            'query' => $query,
        ];

        $result = PrintService::getService('admin_print', $data)->handle();

        $this->assertArrayHasKey('warehouseEntry', $result);
    }

    public function testRunWithNotFoundFail()
    {
        $query = \App\InboundOrder::query();

        $data = [
            'id' => 99999,
            'query' => $query,
        ];

        $this->expectException(\App\Exceptions\LogicException::class);

        PrintService::getService('admin_print', $data)->handle();
    }
}
