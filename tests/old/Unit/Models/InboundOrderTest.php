<?php

namespace Tests\old\Unit\Models;

use App\Helper;
use App\InboundOrder;
use App\Services\Internal\Notify\Feishu;
use App\User;
use Database\Seeders\TestingSeeder;
use Tests\old\FeatureTestCase;

class InboundOrderTest extends FeatureTestCase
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

    public function testInboundOrderAbsolutePath()
    {
        $inboundOrder = factory(InboundOrder::class)->create([
            'commercial_invoice_url' => config('filesystems.disks.oss.domains') . '/' . '/commercial-invoices/2024/11/a7d0c9f2.xlsx',
            'packing_list_url' => config('filesystems.disks.oss.domains') . '/' . 'packing-lists/2024/11/4347be1b.xlsx',
            'customs_file_url' => config('filesystems.disks.oss.domains') . '/' . 'custom-files/2024/11/48999738.xlsx'
        ]);
        $this->assertDatabaseHas('inbound_orders', [
            'id' => $inboundOrder->id,
            'commercial_invoice_url' => 'commercial-invoices/2024/11/a7d0c9f2.xlsx',
            'packing_list_url' => 'packing-lists/2024/11/4347be1b.xlsx',
            'customs_file_url' => 'custom-files/2024/11/48999738.xlsx'
        ]);
    }

    public function testInboundOrderRelativePath()
    {
        $inboundOrder = factory(InboundOrder::class)->create([
            'commercial_invoice_url' => '/commercial-invoices/2024/11/a7d0c9f2.xlsx',
            'packing_list_url' => '/packing-lists/2024/11/4347be1b.xlsx',
            'customs_file_url' => '/custom-files/2024/11/48999738.xlsx'
        ]);
        $this->assertEquals(
            Helper::ossUrl('commercial-invoices/2024/11/a7d0c9f2.xlsx'),
            $inboundOrder->commercial_invoice_url
        );
        $this->assertEquals(
            Helper::ossUrl('packing-lists/2024/11/4347be1b.xlsx'),
            $inboundOrder->packing_list_url
        );
        $this->assertEquals(
            Helper::ossUrl('custom-files/2024/11/48999738.xlsx'),
            $inboundOrder->customs_file_url
        );
    }

    public function testCalcEntryId()
    {
        $today = date('ymd');
        $user1 = factory(User::class)->create();
        $id1 = InboundOrder::calcEntryId($user1->id);
        $this->assertEquals('A' . $user1->id . $today, substr($id1, 0, -5));
        $id1 = substr($id1, -5);
        $id2 = InboundOrder::calcEntryId($user1->id);
        $id2 = substr($id2, -5);
        $this->assertNotEquals($id1, $id2);
        $this->assertEquals($id1 + 1, $id2);
    }
}
