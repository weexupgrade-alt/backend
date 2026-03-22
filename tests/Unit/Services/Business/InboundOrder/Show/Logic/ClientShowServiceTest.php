<?php

namespace Tests\Unit\Services\Business\InboundOrder\Show\Logic;

use App\Commodity;
use App\InboundOrder;
use App\InboundOrderBox;
use App\InboundOrderBoxItem;
use App\Services\Business\InboundOrder\Show\ShowService;
use Tests\TestCase;

class ClientShowServiceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $token = auth()->login($this->user);
        $this->withHeaders([
            'Authorization' => 'Bearer ' . $token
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
            'exportExcel' => false,
        ];

        $result = ShowService::getService('client_show', $data)->handle();

        $this->assertNotNull($result);
    }

    public function testRunWithNotFoundSuccess()
    {
        $query = \App\InboundOrder::query();

        $data = [
            'id' => 99999,
            'query' => $query,
            'exportExcel' => false,
        ];

        $result = ShowService::getService('client_show', $data)->handle();

        $this->assertNull($result);
    }
}
