<?php

namespace Tests\Unit\Services\Business\InboundOrder\Update\Logic;

use App\Commodity;
use App\InboundOrder;
use App\InboundOrderBox;
use App\InboundOrderBoxItem;
use App\Services\Business\InboundOrder\Update\UpdateService;
use Tests\TestCase;

class UpdateBeforeShippingServiceTest extends TestCase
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
            'trackingNumber' => 'ORIGINAL123',
            'remark' => 'Original remark',
        ]);

        $commodity = factory(Commodity::class)->create();

        $data = [
            'id' => $inboundOrder->id,
            'trackingNumber' => 'UPDATEDTRACKING',
            'remark' => 'Updated remark',
            'boxes' => [
                [
                    'count' => 1,
                    'items' => [
                        [
                            'id' => $commodity->id,
                            'count' => 10,
                        ],
                    ],
                ],
            ],
        ];

        $service = UpdateService::getService('update_before_shipping', $data);
        $result = $service->handle();

        $this->assertIsArray($result);

        $inboundOrder->refresh();
        $this->assertEquals('UPDATEDTRACKING', $inboundOrder->trackingNumber);
        $this->assertEquals('Updated remark', $inboundOrder->remark);
    }

    public function testRunWithBoxesInDraftStateSuccess()
    {
        $commodity = factory(Commodity::class)->create();
        $inboundOrder = factory(InboundOrder::class)->create([
            'warehouse_id' => 1,
            'state' => InboundOrder::STATE_DRAFT,
        ]);

        $oldBox = factory(InboundOrderBox::class)->create([
            'entry_id' => $inboundOrder->id,
            'state' => InboundOrderBox::STATE_DRAFT,
        ]);
        factory(InboundOrderBoxItem::class)->create([
            'box_id' => $oldBox->id,
            'commodity_id' => $commodity->id,
            'count' => 10,
        ]);

        $newCommodity = factory(Commodity::class)->create();

        $data = [
            'id' => $inboundOrder->id,
            'boxes' => [
                [
                    'count' => 1,
                    'items' => [
                        [
                            'id' => $newCommodity->id,
                            'count' => 50,
                        ],
                    ],
                ],
            ],
        ];

        $service = UpdateService::getService('update_before_shipping', $data);
        $service->handle();

        $inboundOrder->refresh();
        $this->assertEquals(50, $inboundOrder->item_count);

        $boxes = InboundOrderBox::where('entry_id', $inboundOrder->id)->get();
        $this->assertEquals(1, $boxes->count());
        $this->assertEquals(InboundOrderBox::STATE_DRAFT, $boxes->first()->state);
    }

    public function testRunWithBoxesInConfirmedStateSuccess()
    {
        $inboundOrder = factory(InboundOrder::class)->create([
            'warehouse_id' => 1,
            'state' => InboundOrder::STATE_CONFIRMED,
        ]);

        $data = [
            'id' => $inboundOrder->id,
            'boxes' => [
                [
                    'count' => 1,
                    'items' => [
                        [
                            'id' => factory(Commodity::class)->create()->id,
                            'count' => 30,
                        ],
                    ],
                ],
            ],
        ];

        $service = UpdateService::getService('update_before_shipping', $data);
        $service->handle();

        $inboundOrder->refresh();
        $boxes = InboundOrderBox::where('entry_id', $inboundOrder->id)->get();
        $this->assertEquals(30, $inboundOrder->item_count);
    }
}
