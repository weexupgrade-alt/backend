<?php

namespace Tests\Feature\Http\Controllers\Admin;

use App\BulkOutboundOrder;
use App\BulkOutboundOrderDelivery;
use App\BulkOutboundOrderDeliveryBox;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\FeatureTestCase;

/**
 * original_file = /www/zipto/app/Http/Controllers/Admin/BulkOutboundOrderDeliveriesController.php
 */
class BulkOutboundOrderDeliveriesControllerTest extends FeatureTestCase
{
    use DatabaseTransactions;


    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
    }

    public function testBatchUploadTracking()
    {
        $trackIngNumber = 'B828372303040021';
        $bulkOutboundOrder = factory(BulkOutboundOrder::class)->create([
            'state' => BulkOutboundOrder::STATE_FINISHED
        ]);
        $bulkOutboundOrderDelivery = factory(BulkOutboundOrderDelivery::class)->create([
            'order_id' => $bulkOutboundOrder->id
        ]);
        $bulkOutboundOrderDeliveryBox = factory(BulkOutboundOrderDeliveryBox::class)->create([
            'tracking_no' => $trackIngNumber,
            'delivery_id' => $bulkOutboundOrderDelivery->id,
        ]);
        $bodyList = array(
            0 =>
                array(
                    'tracking_numbers' => $trackIngNumber,
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /admin/bulk-outbound-order-deliveries/472450162388766720/batch-upload-tracking
             * method = PATCH
             * body = [{"tracking_numbers":"B828372303040021"}]
             */
            $response = $this->adminSignIn()->json('PATCH', 'admin/bulk-outbound-order-deliveries/' . $bulkOutboundOrderDelivery->id . '/batch-upload-tracking', $body);
            $response->assertStatus(200);
        }
    }
}
