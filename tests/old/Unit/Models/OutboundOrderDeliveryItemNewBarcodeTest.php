<?php

namespace Tests\old\Unit\Models;

use App\Helper;
use App\Models\OutboundOrderDeliveryItemNewBarcode;
use App\Services\Internal\Notify\Feishu;
use App\User;
use Database\Seeders\TestingSeeder;
use Tests\old\FeatureTestCase;

class OutboundOrderDeliveryItemNewBarcodeTest extends FeatureTestCase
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

    public function testOutboundOrderDeliveryItemNewBarcodeAbsolutePath()
    {
        $batch = factory(OutboundOrderDeliveryItemNewBarcode::class)->create([
            'new_barcode_image_url' => config('filesystems.disks.oss.domains') . '/' . 'uploads/2024/12/fbe29195-b357-4599-9ebf-f28367a20c71',
        ]);
        $this->assertDatabaseHas('outbound_order_item_new_barcodes', [
            'id' => $batch->id,
            'new_barcode_image_url' => 'uploads/2024/12/fbe29195-b357-4599-9ebf-f28367a20c71',
        ]);
    }

    public function testOutboundOrderDeliveryItemNewBarcodeRelativePath()
    {
        $batch = factory(OutboundOrderDeliveryItemNewBarcode::class)->create([
            'new_barcode_image_url' => 'uploads/2024/12/fbe29195-b357-4599-9ebf-f28367a20c71',
        ]);
        $this->assertequals(
            Helper::ossUrl('uploads/2024/12/fbe29195-b357-4599-9ebf-f28367a20c71'),
            $batch->new_barcode_image_url
        );
    }
}
