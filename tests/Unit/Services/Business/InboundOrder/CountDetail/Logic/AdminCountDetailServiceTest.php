<?php

namespace Tests\Unit\Services\Business\InboundOrder\CountDetail\Logic;

use App\Commodity;
use App\InboundOrder;
use App\InboundOrderBox;
use App\InboundOrderBoxItem;
use App\Services\Business\InboundOrder\CountDetail\CountDetailService;
use Tests\TestCase;

class AdminCountDetailServiceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $token = auth()->login($this->user);
        $this->withHeaders([
            'Authorization' => 'Bearer ' . $token
        ]);
    }

    public function testRunWithTransportSuccess()
    {
        $commodity = factory(Commodity::class)->create();
        $inboundOrder = factory(InboundOrder::class)->create([
            'warehouse_id' => 1,
            'user_id' => $this->user->id,
            'is_transport' => true,
        ]);
        $box = factory(InboundOrderBox::class)->create([
            'entry_id' => $inboundOrder->id,
        ]);
        $boxItem = factory(InboundOrderBoxItem::class)->create([
            'box_id' => $box->id,
            'commodity_id' => $commodity->id,
            'count' => 10,
        ]);

        $data = [
            'id' => $inboundOrder->id,
        ];

        $result = CountDetailService::getService('admin_count_detail', $data)->handle();

        $this->assertTrue($result['success']);
    }

    public function testRunWithNonTransportSuccess()
    {
        $commodity = factory(Commodity::class)->create();
        $inboundOrder = factory(InboundOrder::class)->create([
            'warehouse_id' => 1,
            'user_id' => $this->user->id,
            'is_transport' => false,
        ]);
        $box = factory(InboundOrderBox::class)->create([
            'entry_id' => $inboundOrder->id,
        ]);
        factory(InboundOrderBoxItem::class)->create([
            'box_id' => $box->id,
            'commodity_id' => $commodity->id,
            'count' => 10,
            'mounted_count' => 5,
            'real_count' => 8,
            'unqualified_count' => 2,
        ]);

        $data = [
            'id' => $inboundOrder->id,
        ];

        $result = CountDetailService::getService('admin_count_detail', $data)->handle();

        $this->assertTrue($result['success']);
    }

    public function testRunWithNotFoundSuccess()
    {
        $data = [
            'id' => 999999999,
        ];

        $result = CountDetailService::getService('admin_count_detail', $data)->handle();

        $this->assertFalse($result['success']);
        $this->assertEquals(400, $result['code']);
    }
}
