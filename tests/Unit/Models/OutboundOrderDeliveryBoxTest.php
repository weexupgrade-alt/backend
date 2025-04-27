<?php

namespace Tests\Unit\Models;

use App\BulkOutboundOrder;
use App\OutboundOrder;
use App\OutboundOrderDeliveryBox;
use App\Services\Internal\Notify\Feishu;
use App\User;
use Database\Seeders\TestingSeeder;
use Tests\FeatureTestCase;

class OutboundOrderDeliveryBoxTest extends FeatureTestCase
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


    public function testSetLabelImageUrlAttribute()
    {
        $order = factory(BulkOutboundOrder::class)->create([
            'order_type' => OutboundOrder::TYPE_TRANSFER,
        ]);
        $box = factory(OutboundOrderDeliveryBox::class)->create([
            'order_id' => $order->id,
            'label_image_url' => config('filesystems.disks.oss.domains') . '/' . 'label-of-pdfs/2024/12/b0571628-cbad-4c04-b9ac-9a51be998210.pdf',
        ]);
        $this->assertDatabaseHas('outbound_order_boxes', [
            'id' => $box->id,
            'label_image_url' => 'label-of-pdfs/2024/12/b0571628-cbad-4c04-b9ac-9a51be998210.pdf',
        ]);
    }
}
