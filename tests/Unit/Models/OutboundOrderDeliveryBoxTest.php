<?php

namespace Tests\Unit\Models;

use App\Models\LabelChangeLog;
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
        $order = factory(OutboundOrder::class)->create([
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

    /**
     * 测试 labelChangeLogs 关联关系
     * @test
     * @group Unit/Models
     * @return void
     */
    public function testLabelChangeLogsRelationSuccess()
    {
        $outboundOrderBox = factory(OutboundOrderDeliveryBox::class)->create();
        factory(LabelChangeLog::class)->create([
            'orderable_type' => OutboundOrderDeliveryBox::class,
            'orderable_id' => $outboundOrderBox->id,
            'change_type' => 'getlabel',
        ]);

        $this->assertTrue($outboundOrderBox->labelChangeLogs()->where('change_type', 'getlabel')->exists());
    }
}
