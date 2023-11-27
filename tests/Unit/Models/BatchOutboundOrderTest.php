<?php

namespace Tests\Unit\Models;

use App\BatchOutboundOrder;
use App\BulkOutboundOrder;
use App\OutboundOrder;
use Tests\TestCase;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Mockery\MockInterface;

class BatchOutboundOrderTest extends TestCase
{
    use DatabaseTransactions;

    public function testCountOrderItemsHasPacSsCountNotZero()
    {
        $this->mock('user_panel', function (MockInterface $mock) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
        });
        $batchOutboundOrder = factory(BatchOutboundOrder::class)->create([]);
        factory(OutboundOrder::class)->create([
            'batch_id' => $batchOutboundOrder->id,
            'shipping_channel_key' => 'PAC_SS'
        ]);
        $data = $batchOutboundOrder->refresh()->countOrderItems();
        $this->assertEquals(1, $data['pac_ss_count']);
    }

    public function testMakeCachedOrderItemsCountAppendPacSsCount()
    {
        $this->mock('user_panel', function (MockInterface $mock) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
        });
        $batchOutboundOrder = factory(BatchOutboundOrder::class)->create([]);
        factory(OutboundOrder::class)->create([
            'batch_id' => $batchOutboundOrder->id,
            'shipping_channel_key' => 'PAC_SS'
        ]);
        $batchOutboundOrder->refresh()->makeCachedOrderItemsCount(true);
        $this->assertEquals(1, $batchOutboundOrder->pac_ss_count);
    }

    public function testMakeCachedOrderItemsCountNotAppendPacSsCount()
    {
        $this->mock('user_panel', function (MockInterface $mock) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
        });
        $batchOutboundOrder = factory(BatchOutboundOrder::class)->create([
            'batchable_type' => \App\BulkOutboundOrder::class
        ]);
        factory(BulkOutboundOrder::class)->create([
            'batch_id' => $batchOutboundOrder->id,
        ]);
        $batchOutboundOrder->refresh()->makeCachedOrderItemsCount(true);
        $this->assertEquals(null, $batchOutboundOrder->pac_ss_count);
    }

    public function testCountOrderItemsPacSsCountIsZero()
    {
        $this->mock('user_panel', function (MockInterface $mock) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
        });
        $batchOutboundOrder = factory(BatchOutboundOrder::class)->create([]);
        factory(OutboundOrder::class)->create([
            'batch_id' => $batchOutboundOrder->id,
            'shipping_channel_key' => 'ZIPTO_EXP'
        ]);
        $data = $batchOutboundOrder->refresh()->countOrderItems();
        $this->assertEquals(0, $data['pac_ss_count']);
    }
}
