<?php

namespace Tests\old\Unit\Models;

use App\InboundOrder;
use App\InboundOrderBox;
use Illuminate\Support\Facades\Http;
use Tests\old\Unit\UnitTestCase;

class InboundOrderBoxTest extends UnitTestCase
{
    public function setUp(): void
    {
        parent::setUp();
        Http::fake([
            '*v1/pdf/warehouse-entry-print*' => Http::response(['url' => 'https://test.pdf'], 200)
        ]);
    }
    public function testCreateState()
    {
        $order = factory(InboundOrder::class)->create([
            'state' => InboundOrder::STATE_DRAFT,
        ]);

        $box = new InboundOrderBox();
        $box->boxId = '123';
        $box->entry_id = $order->id;
        $box->save();

        $box->refresh();
        $this->assertEquals(InboundOrderBox::STATE_DRAFT, $box->state);

        $order->runEvent('confirm');

        $box->refresh();
        $this->assertEquals(InboundOrderBox::STATE_WAIT, $box->state);
    }
}
