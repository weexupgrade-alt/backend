<?php

namespace Controllers\Home;

use App\Models\BulkOutboundOrderDeliveryItemNewBarcode;
use App\User;
use Database\Seeders\TestingSeeder;
use Tests\FeatureTestCase;

class OutboundOrderDeliveryItemNewBarcodesControllerTest extends FeatureTestCase
{
    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel();
        $userInfo = User::where(['id' => 80000])->first();
        $this->signIn($userInfo);
    }

    public function testUpdatePdf()
    {
        $newBarcode = factory(BulkOutboundOrderDeliveryItemNewBarcode::class)->create();

        $data = [
            'new_barcode_image_url' => '"/label-of-images/2024/11/label-image-of-3324-O800002411110001',
            'new_barcode' => '1234567890'
        ];

        $response = $this->patchJson(route('home.delivery-item-new-barcodes.update-pdf', $newBarcode->id), $data);

        $response->assertStatus(200);

        $response->assertJsonStructure([
            'data' => [
                'id',
                'new_barcode_image_url',
                'new_barcode'
            ],
            'meta',
            'message',
            'code'
        ]);

        $this->assertDatabaseHas('bulk_outbound_order_delivery_item_new_barcodes', [
            'id' => $newBarcode->id,
            'new_barcode_image_url' => $data['new_barcode_image_url'],
            'new_barcode' => $data['new_barcode']
        ]);
    }
}
