<?php

namespace Services\Business\InboundOrder\Business;

use App\InboundOrder;
use App\Services\Business\InboundOrder\Business\Reservation\ReservationService;
use Tests\TestCase;

class ReservationServiceTest extends TestCase
{
    public function testReservationWithValidateError()
    {
        $data = [];
        try {
            $service = new ReservationService($data);
        } catch (\Exception $e) {
            $this->assertEquals('垛口必须填写', $e->getMessage());
        }

        $data['location'] = 'A';
        try {
            $service = new ReservationService($data);
        } catch (\Exception $e) {
            $this->assertEquals('订单号必须填写', $e->getMessage());
        }

        $inboundOrder = factory(InboundOrder::class)->create([
            'user_id' => 80000,
        ]);
        $data['entryId'] = $inboundOrder->entryId;
        try {
            $service = new ReservationService($data);
        } catch (\Exception $e) {
            $this->assertEquals('开始时间必须填写', $e->getMessage());
        }

        $data['start_at'] = now();
        try {
            $service = new ReservationService($data);
        } catch (\Exception $e) {
            $this->assertEquals('结束时间必须填写', $e->getMessage());
        }

        $data['end_at'] = now();
        try {
            $service = new ReservationService($data);
        } catch (\Exception $e) {
            $this->assertEquals('仓库编号必填', $e->getMessage());
        }

        $data['warehouse_id'] = 1;
        $service = new ReservationService($data);
        $inboundOrder = $service->reservation();
        $this->assertNotNull($inboundOrder);
    }
}
