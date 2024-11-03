<?php

namespace Tests\Feature\Http\Controllers\Home;

use App\BulkOutboundOrder;
use App\BulkOutboundOrderDelivery;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\FeatureTestCase;

/**
 * original_file = /www/zipto/app/Http/Controllers/Bulk/OutboundOrderDeliveriesController.php
 */
class OutboundOrderDeliveriesControllerTest extends FeatureTestCase
{
    use DatabaseTransactions;


    /**
     * @return void
     */
    public function testUpdateSlip()
    {
        $this->hostUserLoginBefore();
        $bodyList = array(
            0 =>
                array(
                    'shipping_channel_key' => 'UPS_GRD',
                    'packing_slip_url' => null,
                    'bill_of_landing' => null,
                    'custom_channel' => 0,
                ),
            1 =>
                array(
                    'shipping_channel_key' => 'truck',
                    'packing_slip_url' => 'https://cdn-assets.iannil.net/packing-slips/2023/04/7074291f-25b1-4c2f-8ee2-d2de08cdf35a',
                    'bill_of_landing' => null,
                    'custom_channel' => 1,
                ),
            2 =>
                array(
                    'shipping_channel_key' => null,
                    'packing_slip_url' => 'https://cdn-assets.iannil.net/packing-slips/2023/04/3f6de2a1-4cd6-4279-bc68-88bfd92e2f6a',
                    'bill_of_landing' => null,
                    'custom_channel' => 1,
                ),
            3 =>
                array(
                    'shipping_channel_key' => null,
                    'packing_slip_url' => 'https://cdn-assets.iannil.net/packing-slips/2023/04/0437d3d1-61f3-440f-9f67-072c792fc301',
                    'bill_of_landing' => null,
                    'custom_channel' => 0,
                ),
            4 =>
                array(
                    'shipping_channel_key' => null,
                    'packing_slip_url' => null,
                    'bill_of_landing' => null,
                    'custom_channel' => 1,
                ),
            5 =>
                array(
                    'shipping_channel_key' => 'FedEx_GRD',
                    'packing_slip_url' => 'https://cdn-assets.iannil.net/packing-slips/2023/04/16586701-76cf-4100-a2d3-fd560a3cc015',
                    'bill_of_landing' => null,
                    'custom_channel' => 1,
                ),
            6 =>
                array(
                    'shipping_channel_key' => null,
                    'packing_slip_url' => 'https://cdn-assets.iannil.net/packing-slips/2023/04/3f6de2a1-4cd6-4279-bc68-88bfd92e2f6a',
                    'bill_of_landing' => null,
                    'custom_channel' => 1,
                ),
            7 =>
                array(
                    'shipping_channel_key' => null,
                    'packing_slip_url' => 'https://cdn-assets.iannil.net/packing-slips/2023/04/d666e552-e43f-4513-9bea-f2382c297dcb',
                    'bill_of_landing' => null,
                    'custom_channel' => 1,
                ),
            8 =>
                array(
                    'shipping_channel_key' => null,
                    'packing_slip_url' => 'https://cdn-assets.iannil.net/packing-slips/2023/04/0437d3d1-61f3-440f-9f67-072c792fc301',
                    'bill_of_landing' => null,
                    'custom_channel' => 0,
                ),
            9 =>
                array(
                    'shipping_channel_key' => null,
                    'packing_slip_url' => 'https://cdn-assets.iannil.net/packing-slips/2023/04/25093a0b-5a80-492d-a49e-dab7465e7fba',
                    'bill_of_landing' => null,
                    'custom_channel' => 0,
                ),
            10 =>
                array(
                    'shipping_channel_key' => null,
                    'packing_slip_url' => null,
                    'bill_of_landing' => null,
                    'custom_channel' => 1,
                ),
            11 =>
                array(
                    'shipping_channel_key' => null,
                    'packing_slip_url' => null,
                    'bill_of_landing' => null,
                    'custom_channel' => 1,
                ),
            12 =>
                array(
                    'shipping_channel_key' => null,
                    'packing_slip_url' => null,
                    'bill_of_landing' => null,
                    'custom_channel' => 1,
                ),
        );
        foreach ($bodyList as $body) {
            $bulkOutboundOrder = factory(BulkOutboundOrder::class)->create([
                'user_id' => 80000,
            ]);
            $bulkOutboundOrderDelivery = factory(BulkOutboundOrderDelivery::class)->create([
                'order_id' => $bulkOutboundOrder->id,
            ]);
            /**
             * url = /home/outbound-order-deliveries/483469411232124928/updateSlip
             * method = PATCH
             * body = [{"shipping_channel_key":"UPS_GRD","packing_slip_url":null,"bill_of_landing":null,"custom_channel":0},{"shipping_channel_key":"truck","packing_slip_url":"https:\/\/cdn-assets.iannil.net\/packing-slips\/2023\/04\/7074291f-25b1-4c2f-8ee2-d2de08cdf35a","bill_of_landing":null,"custom_channel":1},{"shipping_channel_key":null,"packing_slip_url":"https:\/\/cdn-assets.iannil.net\/packing-slips\/2023\/04\/3f6de2a1-4cd6-4279-bc68-88bfd92e2f6a","bill_of_landing":null,"custom_channel":1},{"shipping_channel_key":null,"packing_slip_url":"https:\/\/cdn-assets.iannil.net\/packing-slips\/2023\/04\/0437d3d1-61f3-440f-9f67-072c792fc301","bill_of_landing":null,"custom_channel":0},{"shipping_channel_key":null,"packing_slip_url":null,"bill_of_landing":null,"custom_channel":1},{"shipping_channel_key":"FedEx_GRD","packing_slip_url":"https:\/\/cdn-assets.iannil.net\/packing-slips\/2023\/04\/16586701-76cf-4100-a2d3-fd560a3cc015","bill_of_landing":null,"custom_channel":1},{"shipping_channel_key":null,"packing_slip_url":"https:\/\/cdn-assets.iannil.net\/packing-slips\/2023\/04\/3f6de2a1-4cd6-4279-bc68-88bfd92e2f6a","bill_of_landing":null,"custom_channel":1},{"shipping_channel_key":null,"packing_slip_url":"https:\/\/cdn-assets.iannil.net\/packing-slips\/2023\/04\/d666e552-e43f-4513-9bea-f2382c297dcb","bill_of_landing":null,"custom_channel":1},{"shipping_channel_key":null,"packing_slip_url":"https:\/\/cdn-assets.iannil.net\/packing-slips\/2023\/04\/0437d3d1-61f3-440f-9f67-072c792fc301","bill_of_landing":null,"custom_channel":0},{"shipping_channel_key":null,"packing_slip_url":"https:\/\/cdn-assets.iannil.net\/packing-slips\/2023\/04\/25093a0b-5a80-492d-a49e-dab7465e7fba","bill_of_landing":null,"custom_channel":0},{"shipping_channel_key":null,"packing_slip_url":null,"bill_of_landing":null,"custom_channel":1},{"shipping_channel_key":null,"packing_slip_url":null,"bill_of_landing":null,"custom_channel":1},{"shipping_channel_key":null,"packing_slip_url":null,"bill_of_landing":null,"custom_channel":1}]
             */
            $response = $this->json('PATCH', 'home/outbound-order-deliveries/' . $bulkOutboundOrderDelivery->id . '/updateSlip', $body);
            $response->assertStatus(200);
        }
    }

    /**
     * @return void
     */
    public function testAddressSaveSuccess()
    {
        $this->hostUserLoginBefore();
        $bulkOutboundOrder = factory(BulkOutboundOrder::class)->create([
            'user_id' => 80000,
        ]);
        $bulkOutboundOrderDelivery = factory(BulkOutboundOrderDelivery::class)->create([
            'order_id' => $bulkOutboundOrder->id,
        ]);
        $response = $this->json('POST', 'home/outbound-order-deliveries/' . $bulkOutboundOrderDelivery->id . '/address-save', [
            'company_name' => 'Amazon',
            'country' => 'US',
            'state' => 'TX',
            'city' => 'Dallas',
            'street1' => '33333 LBJ FWY',
            'street2' => null,
            'postal_code' => '75241',
            'street3' => null,
        ]);
        $response->assertStatus(200);

    }

    public function testAddressSaveNotFound()
    {
        $this->hostUserLoginBefore();
        $bulkOutboundOrder = factory(BulkOutboundOrder::class)->create([
            'user_id' => 80000,
        ]);
        $bulkOutboundOrderDelivery = factory(BulkOutboundOrderDelivery::class)->create([
            'order_id' => $bulkOutboundOrder->id,
        ]);
        $bulkOutboundOrder->delete(); // 作废订单
        $response = $this->json('POST', 'home/outbound-order-deliveries/' . $bulkOutboundOrderDelivery->id . '/address-save', [
            'company_name' => 'Amazon',
            'country' => 'US',
            'state' => 'TX',
            'city' => 'Dallas',
            'street1' => '33333 LBJ FWY',
            'street2' => null,
            'postal_code' => '75241',
            'street3' => null,
        ]);
        $response->assertStatus(422);
        $this->assertEquals($response->json('message'), "找不到对应的出库订单,请检查订单是否已作废");
    }

    /**
     * @return void
     */
    public function testBatchUploadTracking()
    {
        $this->hostUserLoginBefore();
        $bodyList = array(
            0 =>
                array(
                    'tracking_numbers' => '1ZR726A70344019508
1ZR726A70349014727
1ZR726A70348109145
1ZR726A70332214766
1ZR726A70342563585
1ZR726A70323089197
1ZR726A70305907603
1ZR726A70341562819
1ZR726A70341718820
1ZR726A70316759637',
                ),
        );
        foreach ($bodyList as $body) {
            $bulkOutboundOrder = factory(BulkOutboundOrder::class)->create([
                'user_id' => 80000,
            ]);
            $bulkOutboundOrderDelivery = factory(BulkOutboundOrderDelivery::class)->create([
                'order_id' => $bulkOutboundOrder->id,
            ]);
            /**
             * url = /home/outbound-order-deliveries/483575116337385472/batch-upload-tracking
             * method = PATCH
             * body = [{"tracking_numbers":"1ZR726A70344019508\n1ZR726A70349014727\n1ZR726A70348109145\n1ZR726A70332214766\n1ZR726A70342563585\n1ZR726A70323089197\n1ZR726A70305907603\n1ZR726A70341562819\t\n1ZR726A70341718820\n1ZR726A70316759637"}]
             */
            $response = $this->json('PATCH', 'home/outbound-order-deliveries/' . $bulkOutboundOrderDelivery->id . '/batch-upload-tracking', $body);
            $response->assertStatus(200);
        }
    }
}
