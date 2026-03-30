<?php

namespace Tests\Unit\Services\Business\InboundOrder\ChangeState\Logic;

use App\InboundOrder;
use App\Services\Business\InboundOrder\ChangeState\ChangeStateService;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ClientChangeStateServiceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $token = auth()->login($this->user);
        $this->withHeaders([
            'Authorization' => 'Bearer ' . $token
        ]);

        Http::fake([
            '*v1/pdf/warehouse-entry-print*' => Http::response(['url' => 'https://test.pdf'], 200)
        ]);
    }

    public function testRunWithConfirmSuccess()
    {
        $inboundOrder = factory(InboundOrder::class)->create([
            'warehouse_id' => 1,
            'is_official_shipper' => false,
            'state' => InboundOrder::STATE_DRAFT,
        ]);

        $data = [
            'id' => $inboundOrder->id,
            'event' => 'confirm',
        ];

        $service = ChangeStateService::getService('client_change_state', $data);
        $result = $service->handle();

        $this->assertArrayHasKey('message', $result);

        $inboundOrder->refresh();
        $this->assertEquals(InboundOrder::STATE_CONFIRMED, $inboundOrder->state);
    }

    public function testRunWithConfirmShippingSuccess()
    {
        $inboundOrder = factory(InboundOrder::class)->create([
            'warehouse_id' => 1,
            'is_official_shipper' => false,
            'state' => InboundOrder::STATE_DRAFT,
        ]);

        $data = [
            'id' => $inboundOrder->id,
            'event' => 'confirm_shipping',
        ];

        $service = ChangeStateService::getService('client_change_state', $data);
        $result = $service->handle();

        $this->assertArrayHasKey('message', $result);
    }

    public function testRunWithConfirmAndOfficialShipperMissingDocumentsFail()
    {
        $inboundOrder = factory(InboundOrder::class)->create([
            'warehouse_id' => 1,
            'is_official_shipper' => true,
            'commercial_invoice_url' => null,
            'packing_list_url' => null,
            'customs_file_url' => null,
            'state' => InboundOrder::STATE_DRAFT,
        ]);

        $data = [
            'id' => $inboundOrder->id,
            'event' => 'confirm',
        ];

        $service = ChangeStateService::getService('client_change_state', $data);

        $this->expectException(\App\Exceptions\LogicException::class);
        $this->expectExceptionMessage(trans('warehouse-entries.change-state.missing-documents'));

        $service->handle();
    }

    public function testRunWithConfirmAndOfficialShipperSuccess()
    {
        $inboundOrder = factory(InboundOrder::class)->create([
            'warehouse_id' => 1,
            'is_official_shipper' => true,
            'commercial_invoice_url' => 'https://example.com/invoice.pdf',
            'packing_list_url' => 'https://example.com/packing.pdf',
            'customs_file_url' => 'https://example.com/customs.pdf',
            'state' => InboundOrder::STATE_DRAFT,
        ]);

        $data = [
            'id' => $inboundOrder->id,
            'event' => 'confirm',
        ];

        $service = ChangeStateService::getService('client_change_state', $data);
        $result = $service->handle();

        $this->assertArrayHasKey('message', $result);
    }
}
