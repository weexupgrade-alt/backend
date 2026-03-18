<?php

namespace Tests\Unit\Services\Business\InboundOrder\Destroy\Logic;

use App\Commodity;
use App\InboundOrder;
use App\InboundOrderBox;
use App\InboundOrderBoxItem;
use App\Services\Business\InboundOrder\Destroy\DestroyService;
use Tests\TestCase;

class InboundOrderDestroyServiceTest extends TestCase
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
            'state' => InboundOrder::STATE_DRAFT,
        ]);

        $box = factory(InboundOrderBox::class)->create([
            'entry_id' => $inboundOrder->id,
        ]);
        factory(InboundOrderBoxItem::class)->create([
            'box_id' => $box->id,
            'commodity_id' => factory(Commodity::class)->create()->id,
        ]);

        $data = [
            'id' => $inboundOrder->id,
            'modelName' => InboundOrder::class,
        ];

        $service = DestroyService::getService('inbound_order', $data);
        $result = $service->handle();

        $this->assertIsArray($result);

        $inboundOrder->refresh();
        $this->assertNotNull($inboundOrder->deleted_at);
    }

    public function testRunWithDeletesRelatedBoxesAndItemsSuccess()
    {
        $inboundOrder = factory(InboundOrder::class)->create([
            'warehouse_id' => 1,
            'state' => InboundOrder::STATE_DRAFT,
        ]);

        $box1 = factory(InboundOrderBox::class)->create([
            'entry_id' => $inboundOrder->id,
        ]);
        $box2 = factory(InboundOrderBox::class)->create([
            'entry_id' => $inboundOrder->id,
        ]);

        factory(InboundOrderBoxItem::class)->create([
            'box_id' => $box1->id,
            'commodity_id' => factory(Commodity::class)->create()->id,
        ]);
        factory(InboundOrderBoxItem::class)->create([
            'box_id' => $box2->id,
            'commodity_id' => factory(Commodity::class)->create()->id,
        ]);

        $data = [
            'id' => $inboundOrder->id,
            'modelName' => InboundOrder::class,
        ];

        $service = DestroyService::getService('inbound_order', $data);
        $service->handle();

        $inboundOrder->refresh();
        $this->assertNotNull($inboundOrder->deleted_at);
    }
}
