<?php

namespace Tests\Unit\Services\Business\InboundOrder\Search\Logic;

use App\InboundOrder;
use App\User;
use App\Services\Business\InboundOrder\Search\SearchService;
use Tests\TestCase;

class AdminSearchServiceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $token = auth()->login($this->user);
        $this->withHeaders([
            'Authorization' => 'Bearer ' . $token
        ]);
    }

    public function testRunWithNonExistentEntryId()
    {
        $data = [
            'id' => 'NONEXISTENT',
        ];

        $service = SearchService::getService('admin_search', $data);

        $this->expectException(\App\Exceptions\LogicException::class);
        $service->handle();
    }

    public function testRunWithDraftState()
    {
        $user = User::find(80000);

        $inboundOrder = factory(InboundOrder::class)->create([
            'warehouse_id' => 1,
            'user_id' => $user->id,
            'state' => InboundOrder::STATE_DRAFT,
        ]);

        $data = [
            'id' => $inboundOrder->entryId,
        ];

        $service = SearchService::getService('admin_search', $data);

        $this->expectException(\App\Exceptions\LogicException::class);
        $service->handle();
    }

    public function testRunWithSearchServiceReturnsCorrectType()
    {
        $user = User::find(80000);

        $inboundOrder = factory(InboundOrder::class)->create([
            'warehouse_id' => 1,
            'user_id' => $user->id,
        ]);

        $inboundOrder->state = InboundOrder::STATE_ON_SHELVES;
        $inboundOrder->save();

        $data = [
            'id' => $inboundOrder->entryId,
        ];

        $service = SearchService::getService('admin_search', $data);
        $result = $service->handle();

        $this->assertArrayHasKey('type', $result);
        $this->assertEquals('show', $result['type']);
    }

    public function testRunWithShowOneBox()
    {
        $user = User::find(80000);

        $inboundOrder = factory(InboundOrder::class)->create([
            'warehouse_id' => 1,
            'user_id' => $user->id,
        ]);

        $inboundOrder->state = InboundOrder::STATE_ON_SHELVES;
        $inboundOrder->save();

        $data = [
            'id' => $inboundOrder->entryId . '.1',
        ];

        $service = SearchService::getService('admin_search', $data);
        $result = $service->handle();

        $this->assertArrayHasKey('type', $result);
        $this->assertEquals('showOneBox', $result['type']);
        $this->assertEquals($inboundOrder->id, $result['id']);
        $this->assertEquals(1, $result['boxId']);
    }
}
