<?php

namespace Tests\Feature\Http\Controllers\Admin;

use App\OutboundOrder;
use App\OutboundOrderDeliveryBox;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\old\FeatureTestCase;

// @codingStandardsIgnoreStart
/**
 * original_file = /www/zipto/app/Http/Controllers/Admin/BulkOutboundOrderDeliveriesController.php
 */
class OutboundOrderDeliveriesControllerTest extends FeatureTestCase
{
    use DatabaseTransactions;


    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
        $this->withoutExceptionHandling();
    }

    public function testBatchUploadTracking()
    {
        $this->withoutExceptionHandling();
        $trackIngNumber = 'B828372303040021';
        $bulkOutboundOrder = factory(OutboundOrder::class)->create([
            'state' => OutboundOrder::STATE_FINISHED,
            'order_type' => OutboundOrder::TYPE_TRANSFER,
        ]);
        $bulkOutboundOrderDeliveryBox = factory(OutboundOrderDeliveryBox::class)->create([
            'tracking_no' => $trackIngNumber,
            'order_id' => $bulkOutboundOrder->id
        ]);
        $bodyList = array(
            0 =>
                array(
                    'tracking_numbers' => $trackIngNumber,
                ),
        );
        foreach ($bodyList as $body) {
            $response = $this->adminSignIn()->json('PATCH', 'admin/outbound-order-deliveries/' . $bulkOutboundOrder->id . '/batch-upload-tracking', $body);
            $response->assertStatus(200);
        }
    }

    public function testAddressSaveSuccess()
    {
        $trackIngNumber = 'B828372303040021';
        $bulkOutboundOrder = factory(OutboundOrder::class)->create([
            'state' => OutboundOrder::STATE_FINISHED
        ]);
        $bulkOutboundOrderDeliveryBox = factory(OutboundOrderDeliveryBox::class)->create([
            'tracking_no' => $trackIngNumber,
            'order_id' => $bulkOutboundOrder->id
        ]);

        $response = $this->adminSignIn()->json('POST', 'admin/outbound-order-deliveries/' . $bulkOutboundOrder->id . '/address-save', [
            'company_name' => 'IL',
            'country' => '美国',
            'state' => 'Chicago',
            'city' => 'CA',
            'street1' => '1111 W 35th St',
            'street2' => null,
            'postal_code' => '60609',
            'street3' => null,
        ]);
        $response->assertStatus(200);
    }
}
// @codingStandardsIgnoreEnd
