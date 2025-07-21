<?php

namespace Tests\Unit\Models;

use App\InboundOrder;
use App\InboundOrderBox;
use Tests\Unit\UnitTestCase;

class InboundOrderBoxTest extends UnitTestCase
{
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
