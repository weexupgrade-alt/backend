<?php

namespace Tests\Unit\Services\Business\InboundOrder\Update\Logic;

use App\Commodity;
use App\InboundOrder;
use App\InboundOrderBox;
use App\InboundOrderBoxItem;
use App\Services\Business\InboundOrder\Update\UpdateService;
use Tests\TestCase;

class ClientUpdateServiceTest extends TestCase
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
        $commodity = factory(Commodity::class)->create();
        $inboundOrder = factory(InboundOrder::class)->create([
            'warehouse_id' => 1,
            'trackingNumber' => 'ORIGINAL123',
            'state' => InboundOrder::STATE_DRAFT,
        ]);

        $box = factory(InboundOrderBox::class)->create([
            'entry_id' => $inboundOrder->id,
        ]);
        factory(InboundOrderBoxItem::class)->create([
            'box_id' => $box->id,
            'commodity_id' => $commodity->id,
            'count' => 10,
        ]);

        $newCommodity = factory(Commodity::class)->create();

        $data = [
            'id' => $inboundOrder->id,
            'data' => [
                'warehouseId' => 1,
                'isOfficialShipper' => false,
                'entryType' => 'partly',
                'trackingNumber' => 'UPDATED456',
                'boxes' => [
                    [
                        'count' => 1,
                        'items' => [
                            [
                                'id' => $newCommodity->id,
                                'count' => 20,
                            ],
                        ],
                    ],
                ],
            ],
        ];

        $service = UpdateService::getService('client_update', $data);
        $result = $service->handle();

        $this->assertIsArray($result);

        $inboundOrder->refresh();
        $this->assertEquals('UPDATED456', $inboundOrder->trackingNumber);
        $this->assertEquals(20, $inboundOrder->item_count);
    }
}
