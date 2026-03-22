<?php

namespace Tests\Unit\Services\Business\InboundOrder\Index\Logic;

use App\InboundOrder;
use App\Services\Business\InboundOrder\Index\IndexService;
use Illuminate\Http\Request;
use Tests\TestCase;

class ClientIndexServiceTest extends TestCase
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
        $inboundOrder = factory(InboundOrder::class)->create([
            'warehouse_id' => 1,
            'user_id' => $this->user->id,
            'state' => InboundOrder::STATE_DRAFT,
        ]);

        $request = new Request([
            'warehouseId' => 1,
            'state' => InboundOrder::STATE_DRAFT,
        ]);

        $baseQuery = \App\InboundOrder::query();

        $data = [
            'request' => $request,
            'baseQuery' => $baseQuery,
            'warehouseId' => 1,
        ];

        $service = IndexService::getService('client_index', $data);
        $service->setTimeRanges([
            'indexFrom' => null,
            'indexTo' => null,
            'exportFrom' => null,
            'exportTo' => null,
        ]);

        $result = $service->handle();

        $this->assertArrayHasKey('data', $result);
        $this->assertArrayHasKey('meta', $result);
    }

    public function testRunWithNoStateSuccess()
    {
        $inboundOrder = factory(InboundOrder::class)->create([
            'warehouse_id' => 1,
            'user_id' => $this->user->id,
        ]);

        $request = new Request([
            'warehouseId' => 1,
        ]);

        $baseQuery = \App\InboundOrder::query();

        $data = [
            'request' => $request,
            'baseQuery' => $baseQuery,
            'warehouseId' => 1,
        ];

        $service = IndexService::getService('client_index', $data);
        $service->setTimeRanges([
            'indexFrom' => null,
            'indexTo' => null,
            'exportFrom' => null,
            'exportTo' => null,
        ]);

        $result = $service->handle();

        $this->assertArrayHasKey('data', $result);
    }

    public function testRunWithDeletedStateSuccess()
    {
        $inboundOrder = factory(InboundOrder::class)->create([
            'warehouse_id' => 1,
            'user_id' => $this->user->id,
        ]);
        $inboundOrder->delete();

        $request = new Request([
            'warehouseId' => 1,
            'state' => InboundOrder::SHOW_STATE_DELETED,
        ]);

        $baseQuery = \App\InboundOrder::query();

        $data = [
            'request' => $request,
            'baseQuery' => $baseQuery,
            'warehouseId' => 1,
        ];

        $service = IndexService::getService('client_index', $data);
        $service->setTimeRanges([
            'indexFrom' => null,
            'indexTo' => null,
            'exportFrom' => null,
            'exportTo' => null,
        ]);

        $result = $service->handle();

        $this->assertArrayHasKey('data', $result);
    }
}
