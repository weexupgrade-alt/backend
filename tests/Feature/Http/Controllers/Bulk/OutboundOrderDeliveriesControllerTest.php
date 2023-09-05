<?php

namespace Tests\Feature\Http\Controllers\Bulk;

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
             * url = /bulk-service/outbound-order-deliveries/483469411232124928/updateSlip
             * method = PATCH
             * body = [{"shipping_channel_key":"UPS_GRD","packing_slip_url":null,"bill_of_landing":null,"custom_channel":0},{"shipping_channel_key":"truck","packing_slip_url":"https:\/\/cdn-assets.iannil.net\/packing-slips\/2023\/04\/7074291f-25b1-4c2f-8ee2-d2de08cdf35a","bill_of_landing":null,"custom_channel":1},{"shipping_channel_key":null,"packing_slip_url":"https:\/\/cdn-assets.iannil.net\/packing-slips\/2023\/04\/3f6de2a1-4cd6-4279-bc68-88bfd92e2f6a","bill_of_landing":null,"custom_channel":1},{"shipping_channel_key":null,"packing_slip_url":"https:\/\/cdn-assets.iannil.net\/packing-slips\/2023\/04\/0437d3d1-61f3-440f-9f67-072c792fc301","bill_of_landing":null,"custom_channel":0},{"shipping_channel_key":null,"packing_slip_url":null,"bill_of_landing":null,"custom_channel":1},{"shipping_channel_key":"FedEx_GRD","packing_slip_url":"https:\/\/cdn-assets.iannil.net\/packing-slips\/2023\/04\/16586701-76cf-4100-a2d3-fd560a3cc015","bill_of_landing":null,"custom_channel":1},{"shipping_channel_key":null,"packing_slip_url":"https:\/\/cdn-assets.iannil.net\/packing-slips\/2023\/04\/3f6de2a1-4cd6-4279-bc68-88bfd92e2f6a","bill_of_landing":null,"custom_channel":1},{"shipping_channel_key":null,"packing_slip_url":"https:\/\/cdn-assets.iannil.net\/packing-slips\/2023\/04\/d666e552-e43f-4513-9bea-f2382c297dcb","bill_of_landing":null,"custom_channel":1},{"shipping_channel_key":null,"packing_slip_url":"https:\/\/cdn-assets.iannil.net\/packing-slips\/2023\/04\/0437d3d1-61f3-440f-9f67-072c792fc301","bill_of_landing":null,"custom_channel":0},{"shipping_channel_key":null,"packing_slip_url":"https:\/\/cdn-assets.iannil.net\/packing-slips\/2023\/04\/25093a0b-5a80-492d-a49e-dab7465e7fba","bill_of_landing":null,"custom_channel":0},{"shipping_channel_key":null,"packing_slip_url":null,"bill_of_landing":null,"custom_channel":1},{"shipping_channel_key":null,"packing_slip_url":null,"bill_of_landing":null,"custom_channel":1},{"shipping_channel_key":null,"packing_slip_url":null,"bill_of_landing":null,"custom_channel":1}]
             */
            $response = $this->json('PATCH', 'bulk-service/outbound-order-deliveries/' . $bulkOutboundOrderDelivery->id . '/updateSlip', $body);
            $response->assertStatus(200);
        }
    }

    /**
     * @return void
     */
    public function testAddressSave()
    {
        $this->hostUserLoginBefore();
        $bodyList = array(
            0 =>
                array(
                    'company_name' => 'Amazon',
                    'country' => 'US',
                    'state' => 'TX',
                    'city' => 'Dallas',
                    'street1' => '33333 LBJ FWY',
                    'street2' => null,
                    'postal_code' => '75241',
                    'street3' => null,
                ),
            1 =>
                array(
                    'company_name' => 'XLX7',
                    'country' => 'US',
                    'state' => 'CA',
                    'city' => 'VICTORVILLE',
                    'street1' => '18580 GATEWAY DR',
                    'street2' => null,
                    'postal_code' => '92394',
                    'street3' => null,
                ),
            2 =>
                array(
                    'company_name' => 'Amazon',
                    'country' => 'US',
                    'state' => 'NC',
                    'city' => 'Charlotte',
                    'street1' => '10240 Old Dowd Road',
                    'street2' => null,
                    'postal_code' => '28214-8082',
                    'street3' => null,
                ),
            3 =>
                array(
                    'company_name' => 'MEM1',
                    'country' => 'US',
                    'state' => 'TN',
                    'city' => 'Memphis',
                    'street1' => '3292 E Holmes Rd',
                    'street2' => null,
                    'postal_code' => '38118-8102',
                    'street3' => null,
                ),
            4 =>
                array(
                    'company_name' => 'MQJ1',
                    'country' => 'US',
                    'state' => 'IN',
                    'city' => 'GREENFIELD',
                    'street1' => '4412 W 300 N',
                    'street2' => null,
                    'postal_code' => '46140-7099',
                    'street3' => null,
                ),
            5 =>
                array(
                    'company_name' => 'MDW2',
                    'country' => 'US',
                    'state' => 'IL',
                    'city' => 'Joliet',
                    'street1' => '250 EMERALD DR',
                    'street2' => null,
                    'postal_code' => '60433-3280',
                    'street3' => null,
                ),
            6 =>
                array(
                    'company_name' => 'GYR3',
                    'country' => 'US',
                    'state' => 'AZ',
                    'city' => 'PHOENIX',
                    'street1' => '8181 W ROOSEVELT ST',
                    'street2' => null,
                    'postal_code' => '85043-2356',
                    'street3' => null,
                ),
            7 =>
                array(
                    'company_name' => 'BOS7',
                    'country' => 'US',
                    'state' => 'MA',
                    'city' => 'Fall River',
                    'street1' => '1180 Innovation Way',
                    'street2' => null,
                    'postal_code' => '02720-4766',
                    'street3' => null,
                ),
            8 =>
                array(
                    'company_name' => 'TEB9',
                    'country' => 'US',
                    'state' => 'NJ',
                    'city' => 'SOMERSET',
                    'street1' => '601 Randolph Road',
                    'street2' => null,
                    'postal_code' => '08873',
                    'street3' => null,
                ),
            9 =>
                array(
                    'company_name' => 'LOWE\'S OF TAMPA PALMS, FL',
                    'country' => 'US',
                    'state' => 'FL',
                    'city' => 'TAMPA',
                    'street1' => '6201 COMMERCE PALMS DRIVE',
                    'street2' => null,
                    'postal_code' => '33647',
                    'street3' => null,
                ),
            10 =>
                array(
                    'company_name' => 'University of Waterloo',
                    'country' => 'US',
                    'state' => 'NY',
                    'city' => 'DEPEW',
                    'street1' => '4392 Broadway',
                    'street2' => null,
                    'postal_code' => '14043',
                    'street3' => null,
                ),
            11 =>
                array(
                    'company_name' => 'MEM1s',
                    'country' => 'US',
                    'state' => 'MS',
                    'city' => 'Olive Branch',
                    'street1' => '9200 Alexander Road',
                    'street2' => null,
                    'postal_code' => '38654',
                    'street3' => null,
                ),
            12 =>
                array(
                    'company_name' => 'LAS1',
                    'country' => 'US',
                    'state' => 'NV',
                    'city' => 'HENDERSON',
                    'street1' => '12300 Bermuda Road',
                    'street2' => null,
                    'postal_code' => '89044-8746',
                    'street3' => null,
                ),
            13 =>
                array(
                    'company_name' => 'ILG1',
                    'country' => 'US',
                    'state' => 'DE',
                    'city' => 'NEW CASTLE',
                    'street1' => '780 S. DuPont Highway',
                    'street2' => null,
                    'postal_code' => '19720-4610',
                    'street3' => null,
                ),
            14 =>
                array(
                    'company_name' => 'LOWE\'S OF TAMPA PALMS, FL',
                    'country' => 'US',
                    'state' => 'TAMPA',
                    'city' => 'FL',
                    'street1' => '6201 COMMERCE PALMS DRIVE',
                    'street2' => null,
                    'postal_code' => '33647',
                    'street3' => null,
                ),
            15 =>
                array(
                    'company_name' => 'LOWE\'S OF SMYRNA, TN',
                    'country' => 'US',
                    'state' => 'SMYRNA',
                    'city' => 'TN',
                    'street1' => '410 GENIE LANE',
                    'street2' => null,
                    'postal_code' => '37167',
                    'street3' => null,
                ),
            16 =>
                array(
                    'company_name' => null,
                    'country' => 'US',
                    'state' => 'MO',
                    'city' => 'Louisiana',
                    'street1' => '3408 Georgia st',
                    'street2' => null,
                    'postal_code' => '63353',
                    'street3' => null,
                ),
            17 =>
                array(
                    'company_name' => null,
                    'country' => 'US',
                    'state' => null,
                    'city' => null,
                    'street1' => null,
                    'street2' => null,
                    'postal_code' => null,
                    'street3' => null,
                ),
            18 =>
                array(
                    'company_name' => null,
                    'country' => '美国',
                    'state' => null,
                    'city' => null,
                    'street1' => null,
                    'street2' => null,
                    'postal_code' => '75241-7203',
                    'street3' => null,
                ),
            19 =>
                array(
                    'company_name' => 'ATL1',
                    'country' => 'US',
                    'state' => 'GA',
                    'city' => 'Atlanta',
                    'street1' => '6055 S Fulton Pkwy',
                    'street2' => null,
                    'postal_code' => '30349',
                    'street3' => null,
                ),
            20 =>
                array(
                    'company_name' => 'Amazon',
                    'country' => 'US',
                    'state' => 'WA',
                    'city' => 'DuPont',
                    'street1' => '2700 Center Drive',
                    'street2' => null,
                    'postal_code' => '98327',
                    'street3' => null,
                ),
            21 =>
                array(
                    'company_name' => 'IL',
                    'country' => '美国',
                    'state' => 'Chicago',
                    'city' => null,
                    'street1' => '1111 W 35th St',
                    'street2' => null,
                    'postal_code' => '60609',
                    'street3' => null,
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
             * url = /bulk-service/outbound-order-deliveries/483563243789488128/address-save
             * method = POST
             * body = [{"company_name":"Amazon","country":"US","state":"TX","city":"Dallas","street1":"33333 LBJ FWY","street2":null,"postal_code":"75241","street3":null},{"company_name":"XLX7","country":"US","state":"CA","city":"VICTORVILLE","street1":"18580 GATEWAY DR","street2":null,"postal_code":"92394","street3":null},{"company_name":"Amazon","country":"US","state":"NC","city":"Charlotte","street1":"10240 Old Dowd Road","street2":null,"postal_code":"28214-8082","street3":null},{"company_name":"MEM1","country":"US","state":"TN","city":"Memphis","street1":"3292 E Holmes Rd","street2":null,"postal_code":"38118-8102","street3":null},{"company_name":"MQJ1","country":"US","state":"IN","city":"GREENFIELD","street1":"4412 W 300 N","street2":null,"postal_code":"46140-7099","street3":null},{"company_name":"MDW2","country":"US","state":"IL","city":"Joliet","street1":"250 EMERALD DR","street2":null,"postal_code":"60433-3280","street3":null},{"company_name":"GYR3","country":"US","state":"AZ","city":"PHOENIX","street1":"8181 W ROOSEVELT ST","street2":null,"postal_code":"85043-2356","street3":null},{"company_name":"BOS7","country":"US","state":"MA","city":"Fall River","street1":"1180 Innovation Way","street2":null,"postal_code":"02720-4766","street3":null},{"company_name":"TEB9","country":"US","state":"NJ","city":"SOMERSET","street1":"601 Randolph Road","street2":null,"postal_code":"08873","street3":null},{"company_name":"LOWE'S OF TAMPA PALMS, FL","country":"US","state":"FL","city":"TAMPA","street1":"6201 COMMERCE PALMS DRIVE","street2":null,"postal_code":"33647","street3":null},{"company_name":"University of Waterloo","country":"US","state":"NY","city":"DEPEW","street1":"4392 Broadway","street2":null,"postal_code":"14043","street3":null},{"company_name":"MEM1s","country":"US","state":"MS","city":"Olive Branch","street1":"9200 Alexander Road","street2":null,"postal_code":"38654","street3":null},{"company_name":"LAS1","country":"US","state":"NV","city":"HENDERSON","street1":"12300 Bermuda Road","street2":null,"postal_code":"89044-8746","street3":null},{"company_name":"ILG1","country":"US","state":"DE","city":"NEW CASTLE","street1":"780 S. DuPont Highway","street2":null,"postal_code":"19720-4610","street3":null},{"company_name":"LOWE'S OF TAMPA PALMS, FL","country":"US","state":"TAMPA","city":"FL","street1":"6201 COMMERCE PALMS DRIVE","street2":null,"postal_code":"33647","street3":null},{"company_name":"LOWE'S OF SMYRNA, TN","country":"US","state":"SMYRNA","city":"TN","street1":"410 GENIE LANE","street2":null,"postal_code":"37167","street3":null},{"company_name":null,"country":"US","state":"MO","city":"Louisiana","street1":"3408 Georgia st","street2":null,"postal_code":"63353","street3":null},{"company_name":null,"country":"US","state":null,"city":null,"street1":null,"street2":null,"postal_code":null,"street3":null},{"company_name":null,"country":"\u7f8e\u56fd","state":null,"city":null,"street1":null,"street2":null,"postal_code":"75241-7203","street3":null},{"company_name":"ATL1","country":"US","state":"GA","city":"Atlanta","street1":"6055 S Fulton Pkwy","street2":null,"postal_code":"30349","street3":null},{"company_name":"Amazon","country":"US","state":"WA","city":"DuPont","street1":"2700 Center Drive","street2":null,"postal_code":"98327","street3":null},{"company_name":"IL","country":"\u7f8e\u56fd","state":"Chicago","city":null,"street1":"1111 W 35th\u00a0St","street2":null,"postal_code":"60609","street3":null}]
             */
            $response = $this->json('POST', 'bulk-service/outbound-order-deliveries/' . $bulkOutboundOrderDelivery->id . '/address-save', $body);
            $response->assertStatus(200);
        }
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
             * url = /bulk-service/outbound-order-deliveries/483575116337385472/batch-upload-tracking
             * method = PATCH
             * body = [{"tracking_numbers":"1ZR726A70344019508\n1ZR726A70349014727\n1ZR726A70348109145\n1ZR726A70332214766\n1ZR726A70342563585\n1ZR726A70323089197\n1ZR726A70305907603\n1ZR726A70341562819\t\n1ZR726A70341718820\n1ZR726A70316759637"}]
             */
            $response = $this->json('PATCH', 'bulk-service/outbound-order-deliveries/' . $bulkOutboundOrderDelivery->id . '/batch-upload-tracking', $body);
            $response->assertStatus(200);
        }
    }
}
