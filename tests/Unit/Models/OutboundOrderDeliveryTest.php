<?php

namespace Tests\Unit\Models;

use App\BulkOutboundOrder;
use App\Helper;
use App\OutboundOrderDelivery;
use App\Services\Notify\Feishu;
use App\User;
use Database\Seeders\TestingSeeder;
use Tests\FeatureTestCase;

class OutboundOrderDeliveryTest extends FeatureTestCase
{
    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $user = User::query()->first();
        $this->mockUserPanel($user->getAttributes());
        // mock Fei Shu 通知
        $this->mock(Feishu::class, function ($mock) {
            $mock->shouldReceive('sendNotifyText')->withAnyArgs();
        });
    }

    public function testAbsolutePath()
    {
        $order = factory(BulkOutboundOrder::class)->create();
        $delivery = factory(OutboundOrderDelivery::class)->create([
            'order_id' => $order->id,
        ]);
        $delivery->update([
            'packing_slip_url' => config('filesystems.disks.oss.domains') . '/' . 'packing-slips/2023/10/7c2a569a-d51c-4905-9288-46c464cb452a',
            'bill_of_landing' => config('filesystems.disks.oss.domains') . '/' . 'bill-of-landings/2022/07/e8171fe4-ec23-4c26-9cb6-cb1cb18a2aa8',
        ]);

        $this->assertDatabaseHas('outbound_order_deliveries', [
            'id' => $delivery->id,
            'packing_slip_url' => 'packing-slips/2023/10/7c2a569a-d51c-4905-9288-46c464cb452a',
            'bill_of_landing' => 'bill-of-landings/2022/07/e8171fe4-ec23-4c26-9cb6-cb1cb18a2aa8',
        ]);
    }

    public function testRelativePath()
    {
        $order = factory(BulkOutboundOrder::class)->create();
        $delivery = factory(OutboundOrderDelivery::class)->create([
            'order_id' => $order->id,
        ]);
        $delivery->update([
            'packing_slip_url' => 'packing-slips/2023/10/7c2a569a-d51c-4905-9288-46c464cb452a',
            'bill_of_landing' => 'bill-of-landings/2022/07/e8171fe4-ec23-4c26-9cb6-cb1cb18a2aa8',
        ]);
        $this->assertEquals(
            Helper::ossUrl('packing-slips/2023/10/7c2a569a-d51c-4905-9288-46c464cb452a'),
            $delivery->packing_slip_url
        );
        $this->assertEquals(
            Helper::ossUrl('bill-of-landings/2022/07/e8171fe4-ec23-4c26-9cb6-cb1cb18a2aa8'),
            $delivery->bill_of_landing
        );
    }
}
