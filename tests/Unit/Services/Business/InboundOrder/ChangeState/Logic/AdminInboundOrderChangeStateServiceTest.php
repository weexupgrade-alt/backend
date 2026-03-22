<?php

namespace Tests\Unit\Services\Business\InboundOrder\ChangeState\Logic;

use App\InboundOrder;
use App\Services\Business\InboundOrder\ChangeState\ChangeStateService;
use Tests\TestCase;

class AdminInboundOrderChangeStateServiceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $token = auth()->login($this->user);
        $this->withHeaders([
            'Authorization' => 'Bearer ' . $token
        ]);
    }

    public function testRunWithApprovedEvent()
    {
        $inboundOrder = factory(InboundOrder::class)->create([
            'warehouse_id' => 1,
            'user_id' => $this->user->id,
            'state' => InboundOrder::STATE_CONFIRMED,
        ]);

        $inboundOrder->state = InboundOrder::STATE_CONFIRMED;
        $inboundOrder->save();

        $data = [
            'id' => $inboundOrder->id,
            'event' => 'approved',
        ];

        $service = ChangeStateService::getService('admin_change_state', $data);
        $result = $service->handle();

        $this->assertArrayHasKey('message', $result);
        $this->assertNotNull($result['message']);

        $inboundOrder->refresh();
        $this->assertEquals(InboundOrder::STATE_SHIPPING, $inboundOrder->state);
    }
}
