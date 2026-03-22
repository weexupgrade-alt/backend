<?php

namespace Tests\Unit\Services\Business\InboundOrder\Index\Logic;

use App\InboundOrder;
use App\Services\Business\InboundOrder\Index\IndexService;
use Tests\TestCase;

class AdminIndexServiceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $token = auth()->login($this->user);
        $this->withHeaders([
            'Authorization' => 'Bearer ' . $token
        ]);
    }

    public function testRunWithPagination()
    {
        $inboundOrder = factory(InboundOrder::class)->create([
            'warehouse_id' => 1,
            'user_id' => $this->user->id,
            'state' => InboundOrder::STATE_DRAFT,
        ]);

        $request = new \Illuminate\Http\Request([
            'warehouseId' => 1,
        ]);

        $query = InboundOrder::query();

        $data = [
            'request' => $request,
            'baseQuery' => $query,
        ];

        $service = IndexService::getService('admin_index', $data);
        $result = $service->handle();

        $this->assertArrayHasKey('data', $result);
        $this->assertNotNull($result['data']);
    }

    public function testRunWithStateFilter()
    {
        $inboundOrder = factory(InboundOrder::class)->create([
            'warehouse_id' => 1,
            'user_id' => $this->user->id,
            'state' => InboundOrder::STATE_DRAFT,
        ]);

        $request = new \Illuminate\Http\Request([
            'warehouseId' => 1,
            'state' => InboundOrder::STATE_DRAFT,
        ]);

        $query = InboundOrder::query();

        $data = [
            'request' => $request,
            'baseQuery' => $query,
        ];

        $service = IndexService::getService('admin_index', $data);
        $result = $service->handle();

        $this->assertArrayHasKey('data', $result);
    }

    public function testRunWithDeletedState()
    {
        $inboundOrder = factory(InboundOrder::class)->create([
            'warehouse_id' => 1,
            'user_id' => $this->user->id,
            'state' => InboundOrder::STATE_DRAFT,
        ]);
        $inboundOrder->delete();

        $request = new \Illuminate\Http\Request([
            'warehouseId' => 1,
            'state' => InboundOrder::SHOW_STATE_DELETED,
        ]);

        $query = InboundOrder::query();

        $data = [
            'request' => $request,
            'baseQuery' => $query,
        ];

        $service = IndexService::getService('admin_index', $data);
        $result = $service->handle();

        $this->assertArrayHasKey('data', $result);
    }

    public function testRunWithOutRequest()
    {
        $this->expectException(\InvalidArgumentException::class);

        $data = [
            'request' => null,
            'baseQuery' => InboundOrder::query(),
        ];

        $service = IndexService::getService('admin_index', $data);
        $service->handle();
    }
}
