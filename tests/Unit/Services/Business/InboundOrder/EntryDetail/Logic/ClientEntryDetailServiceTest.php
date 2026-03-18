<?php

namespace Tests\Unit\Services\Business\InboundOrder\EntryDetail\Logic;

use App\Commodity;
use App\InboundOrder;
use App\InboundOrderBox;
use App\InboundOrderBoxItem;
use App\Services\Business\InboundOrder\EntryDetail\EntryDetailService;
use Tests\TestCase;

class ClientEntryDetailServiceTest extends TestCase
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
            'count' => 10,
        ]);

        $data = [
            'id' => $inboundOrder->id,
        ];

        $result = EntryDetailService::getService('client_entry_detail', $data)->handle();

        $this->assertIsArray($result);
    }

    public function testRunWithEmptyItemsSuccess()
    {
        $inboundOrder = factory(InboundOrder::class)->create([
            'warehouse_id' => 1,
            'user_id' => $this->user->id,
        ]);

        $data = [
            'id' => $inboundOrder->id,
        ];

        $result = EntryDetailService::getService('client_entry_detail', $data)->handle();

        $this->assertEmpty($result);
    }
}
