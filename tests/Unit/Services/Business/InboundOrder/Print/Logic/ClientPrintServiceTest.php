<?php

namespace Tests\Unit\Services\Business\InboundOrder\Print\Logic;

use App\Commodity;
use App\InboundOrder;
use App\InboundOrderBox;
use App\InboundOrderBoxItem;
use App\Services\Business\InboundOrder\Print\PrintService;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ClientPrintServiceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $token = auth()->login($this->user);
        $this->withHeaders([
            'Authorization' => 'Bearer ' . $token
        ]);

        Http::fake([
            '*v1/pdf/warehouse-entry-print*' => Http::response(['url' => 'https://test.pdf'], 200)
        ]);
    }

    public function testRunSuccess()
    {
        $commodity = factory(Commodity::class)->create();
        $inboundOrder = factory(InboundOrder::class)->create([
            'warehouse_id' => 1,
            'user_id' => $this->user->id,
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

        $result = PrintService::getService('client_print', $data)->handle();

        $this->assertArrayHasKey('url', $result);
    }

    public function testRunWithNotFoundFail()
    {
        $query = \App\InboundOrder::query();

        $data = [
            'id' => 99999,
            'query' => $query,
        ];

        $this->expectException(\App\Exceptions\LogicException::class);

        PrintService::getService('client_print', $data)->handle();
    }
}
