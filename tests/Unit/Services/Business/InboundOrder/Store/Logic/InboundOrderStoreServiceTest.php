<?php

namespace Tests\Unit\Services\Business\InboundOrder\Store\Logic;

use App\Commodity;
use App\InboundOrder;
use App\InboundOrderBox;
use App\InboundOrderBoxItem;
use App\Services\Business\InboundOrder\Store\StoreService;
use Tests\TestCase;

class InboundOrderStoreServiceTest extends TestCase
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

        $data = [
            'data' => [
                'warehouseId' => 1,
                'isOfficialShipper' => false,
                'entryType' => 'partly',
                'trackingNumber' => 'TEST123456',
                'boxes' => [
                    [
                        'count' => 2,
                        'items' => [
                            [
                                'id' => $commodity->id,
                                'count' => 10,
                            ],
                        ],
                    ],
                ],
            ],
        ];

        $service = StoreService::getService('inbound_order', $data);
        $result = $service->handle();

        $this->assertIsArray($result);

        $this->assertDatabaseHas('inbound_orders', [
            'warehouse_id' => 1,
            'trackingNumber' => 'TEST123456',
        ]);

        $inboundOrder = InboundOrder::where('trackingNumber', 'TEST123456')->first();
        $this->assertNotNull($inboundOrder);
        $this->assertEquals(20, $inboundOrder->item_count);

        $this->assertDatabaseHas('inbound_order_boxes', [
            'entry_id' => $inboundOrder->id,
        ]);

        $boxes = InboundOrderBox::where('entry_id', $inboundOrder->id)->get();
        $this->assertEquals(2, $boxes->count());

        $boxItems = InboundOrderBoxItem::whereIn('box_id', $boxes->pluck('id'))->get();
        $this->assertEquals(2, $boxItems->count());
    }

    public function testRunWithMultipleBoxesSuccess()
    {
        $commodity1 = factory(Commodity::class)->create();
        $commodity2 = factory(Commodity::class)->create();

        $data = [
            'data' => [
                'warehouseId' => 1,
                'isOfficialShipper' => false,
                'entryType' => 'partly',
                'trackingNumber' => 'TEST654321',
                'boxes' => [
                    [
                        'count' => 1,
                        'items' => [
                            [
                                'id' => $commodity1->id,
                                'count' => 5,
                            ],
                        ],
                    ],
                    [
                        'count' => 1,
                        'items' => [
                            [
                                'id' => $commodity2->id,
                                'count' => 8,
                            ],
                        ],
                    ],
                ],
            ],
        ];

        $service = StoreService::getService('inbound_order', $data);
        $service->handle();

        $inboundOrder = InboundOrder::where('trackingNumber', 'TEST654321')->first();
        $this->assertNotNull($inboundOrder);
        $this->assertEquals(13, $inboundOrder->item_count);
    }

    public function testRunWithOfficialShipperSuccess()
    {
        $commodity = factory(Commodity::class)->create();

        $data = [
            'data' => [
                'warehouseId' => 1,
                'isOfficialShipper' => true,
                'entryType' => 'full',
                'loadType' => 'floor',
                'commercialInvoiceUrl' => 'https://example.com/invoice.pdf',
                'packingListUrl' => 'https://example.com/packing.pdf',
                'customsFileUrl' => 'https://example.com/customs.pdf',
                'boxes' => [
                    [
                        'count' => 1,
                        'items' => [
                            [
                                'id' => $commodity->id,
                                'count' => 100,
                            ],
                        ],
                    ],
                ],
            ],
        ];

        $service = StoreService::getService('inbound_order', $data);
        $service->handle();

        $this->assertDatabaseHas('inbound_orders', [
            'is_official_shipper' => true,
            'load_type' => 'floor',
        ]);
    }
}
