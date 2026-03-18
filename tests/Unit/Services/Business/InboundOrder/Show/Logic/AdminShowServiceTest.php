<?php

namespace Tests\Unit\Services\Business\InboundOrder\Show\Logic;

use App\InboundOrder;
use App\Services\Business\InboundOrder\Show\ShowService;
use Tests\TestCase;

class AdminShowServiceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $token = auth()->login($this->user);
        $this->withHeaders([
            'Authorization' => 'Bearer ' . $token
        ]);
    }

    public function testRunWithBasic()
    {
        $inboundOrder = factory(InboundOrder::class)->create([
            'warehouse_id' => 1,
            'user_id' => $this->user->id,
            'state' => InboundOrder::STATE_DRAFT,
        ]);

        $data = [
            'id' => $inboundOrder->id,
            'query' => InboundOrder::query(),
            'exportExcel' => false,
        ];

        $service = ShowService::getService('admin_show', $data);
        $result = $service->handle();

        $this->assertNotNull($result);
        $this->assertEquals($inboundOrder->id, $result->id);
    }

    public function testRunWithNonExistentId()
    {
        $data = [
            'id' => 999999,
            'query' => InboundOrder::query(),
            'exportExcel' => false,
        ];

        $service = ShowService::getService('admin_show', $data);
        $result = $service->handle();

        $this->assertNull($result);
    }

    public function testRunWithShowOneBox()
    {
        $inboundOrder = factory(InboundOrder::class)->create([
            'warehouse_id' => 1,
            'user_id' => $this->user->id,
            'state' => InboundOrder::STATE_DRAFT,
        ]);

        $data = [
            'id' => $inboundOrder->id,
            'boxId' => 'BOX001',
            'query' => InboundOrder::query(),
        ];

        $service = ShowService::getService('admin_show_one_box', $data);
        $result = $service->handle();

        $this->assertArrayHasKey('boxes', $result);
    }
}
