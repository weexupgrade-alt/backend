<?php

namespace Tests\Feature\Http\Controllers\Home;

use App\OutboundOrder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\old\FeatureTestCase;

// @codingStandardsIgnoreStart
/**
 * original_file = /www/zipto/app/Http/Controllers/Bulk/OutboundOrderDeliveriesController.php
 */
class OutboundOrderDeliveriesControllerTest extends FeatureTestCase
{
    use DatabaseTransactions;


    /**
     * @group outbound-validation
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
            $bulkOutboundOrder = factory(OutboundOrder::class)->create([
                'user_id' => 80000,
                'order_type' => OutboundOrder::TYPE_TRANSFER
            ]);
            /**
             * url = /home/outbound-order-deliveries/483469411232124928/updateSlip
             * method = PATCH
             * body = [{"shipping_channel_key":"UPS_GRD","packing_slip_url":null,"bill_of_landing":null,"custom_channel":0},{"shipping_channel_key":"truck","packing_slip_url":"https:\/\/cdn-assets.iannil.net\/packing-slips\/2023\/04\/7074291f-25b1-4c2f-8ee2-d2de08cdf35a","bill_of_landing":null,"custom_channel":1},{"shipping_channel_key":null,"packing_slip_url":"https:\/\/cdn-assets.iannil.net\/packing-slips\/2023\/04\/3f6de2a1-4cd6-4279-bc68-88bfd92e2f6a","bill_of_landing":null,"custom_channel":1},{"shipping_channel_key":null,"packing_slip_url":"https:\/\/cdn-assets.iannil.net\/packing-slips\/2023\/04\/0437d3d1-61f3-440f-9f67-072c792fc301","bill_of_landing":null,"custom_channel":0},{"shipping_channel_key":null,"packing_slip_url":null,"bill_of_landing":null,"custom_channel":1},{"shipping_channel_key":"FedEx_GRD","packing_slip_url":"https:\/\/cdn-assets.iannil.net\/packing-slips\/2023\/04\/16586701-76cf-4100-a2d3-fd560a3cc015","bill_of_landing":null,"custom_channel":1},{"shipping_channel_key":null,"packing_slip_url":"https:\/\/cdn-assets.iannil.net\/packing-slips\/2023\/04\/3f6de2a1-4cd6-4279-bc68-88bfd92e2f6a","bill_of_landing":null,"custom_channel":1},{"shipping_channel_key":null,"packing_slip_url":"https:\/\/cdn-assets.iannil.net\/packing-slips\/2023\/04\/d666e552-e43f-4513-9bea-f2382c297dcb","bill_of_landing":null,"custom_channel":1},{"shipping_channel_key":null,"packing_slip_url":"https:\/\/cdn-assets.iannil.net\/packing-slips\/2023\/04\/0437d3d1-61f3-440f-9f67-072c792fc301","bill_of_landing":null,"custom_channel":0},{"shipping_channel_key":null,"packing_slip_url":"https:\/\/cdn-assets.iannil.net\/packing-slips\/2023\/04\/25093a0b-5a80-492d-a49e-dab7465e7fba","bill_of_landing":null,"custom_channel":0},{"shipping_channel_key":null,"packing_slip_url":null,"bill_of_landing":null,"custom_channel":1},{"shipping_channel_key":null,"packing_slip_url":null,"bill_of_landing":null,"custom_channel":1},{"shipping_channel_key":null,"packing_slip_url":null,"bill_of_landing":null,"custom_channel":1}]
             */
            $response = $this->json('PATCH', 'home/outbound-order-deliveries/' . $bulkOutboundOrder->id . '/updateSlip', $body);
            $response->assertStatus(200);
        }
    }

    /**
     * 更新配送单 - 显性校验测试
     * @group outbound-validation
     */
    public function testUpdateSlipRequestValidation()
    {
        $this->hostUserLoginBefore();
        // 测试无效的 `id` - 非整数
        $response = $this->json('PATCH', route('home.outbound-order-deliveries.update-slip', [
            'id' => 'invalid-id',  // 非整数
            'shipping_channel_key' => 'FedEx',
            'packing_slip_url' => '/slip.pdf',
            'bill_of_landing' => '/bill.pdf',
            'custom_channel' => 1,
        ]));
        $response->assertStatus(400)
            ->assertJson([
                'message' => 'id 必须是个整数',
            ]);

        // 测试 `id` 小于 1
        $response = $this->json('PATCH', route('home.outbound-order-deliveries.update-slip', [
            'id' => 0,  // 小于 1
            'shipping_channel_key' => 'FedEx',
            'packing_slip_url' => '/slip.pdf',
            'bill_of_landing' => '/bill.pdf',
            'custom_channel' => 1,
        ]));
        $response->assertStatus(400)
            ->assertJson([
                'message' => 'id 的最小长度为 1 位',
            ]);

        // 测试 `shipping_channel_key` 长度超出限制
        $response = $this->json('PATCH', route('home.outbound-order-deliveries.update-slip', [
            'id' => 123,
            'shipping_channel_key' => str_repeat('a', 256),  // 长度超过 255
            'packing_slip_url' => '/slip.pdf',
            'bill_of_landing' => '/bill.pdf',
            'custom_channel' => 1,
        ]));
        $response->assertStatus(400)
            ->assertJson([
                'message' => 'shipping channel key 的最大长度为 255 字符',
            ]);

        // 测试 `custom_channel` 非 0 或 1
        $response = $this->json('PATCH', route('home.outbound-order-deliveries.update-slip', [
            'id' => 123,
            'shipping_channel_key' => 'FedEx',
            'packing_slip_url' => '/slip.pdf',
            'bill_of_landing' => '/bill.pdf',
            'custom_channel' => 3,  // 非 0 或 1
        ]));
        $response->assertStatus(400)
            ->assertJson([
                'message' => '选定的 custom channel 是无效的',
            ]);
    }

    /**
     * @return void
     * @group outbound-validation
     */
    public function testAddressSaveSuccess()
    {
        $this->hostUserLoginBefore();
        $bulkOutboundOrder = factory(OutboundOrder::class)->create([
            'user_id' => 80000,
        ]);
        $response = $this->json('POST', 'home/outbound-order-deliveries/' . $bulkOutboundOrder->id . '/address-save', [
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

    /**
     * 地址保存请求 - 显性校验测试
     * @group outbound-validation
     */
    public function testAddressSaveRequestValidation()
    {
        $this->hostUserLoginBefore();

        // 3. 测试 `id` 小于 1
        $response = $this->json('POST', route('home.outbound-order-delivery.address-save', [
            'id' => 0,  // 小于 1
            'company_name' => 'Company ABC',
            'country' => 'Country XYZ',
            'state' => 'State ABC',
            'street1' => '123 Street Name',
            'street2' => 'Suite 101',
            'street3' => 'Floor 2',
            'postal_code' => '12345',
        ]));
        $response->assertStatus(400)
            ->assertJson([
                'message' => 'id 的最小长度为 1 位',
            ]);

        // 4. 测试 `company_name` 字段长度超出限制
        $response = $this->json('POST', route('home.outbound-order-delivery.address-save', [
            'id' => 123,
            'company_name' => str_repeat('a', 256),  // 长度超过 255
            'country' => 'Country XYZ',
            'state' => 'State ABC',
            'street1' => '123 Street Name',
            'street2' => 'Suite 101',
            'street3' => 'Floor 2',
            'postal_code' => '12345',
        ]));
        $response->assertStatus(400)
            ->assertJson([
                'message' => 'company name 的最大长度为 255 字符',
            ]);
    }

    public function testAddressSaveNotFound()
    {
        $this->hostUserLoginBefore();
        $bulkOutboundOrder = factory(OutboundOrder::class)->create([
            'user_id' => 80000,
        ]);
        $bulkOutboundOrder->delete(); // 作废订单
        $response = $this->json('POST', 'home/outbound-order-deliveries/' . $bulkOutboundOrder->id . '/address-save', [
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
     * @group outbound-validation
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
            $bulkOutboundOrder = factory(OutboundOrder::class)->create([
                'order_type' => OutboundOrder::TYPE_TRANSFER,
                'user_id' => 80000,
            ]);
            /**
             * url = /home/outbound-order-deliveries/483575116337385472/batch-upload-tracking
             * method = PATCH
             * body = [{"tracking_numbers":"1ZR726A70344019508\n1ZR726A70349014727\n1ZR726A70348109145\n1ZR726A70332214766\n1ZR726A70342563585\n1ZR726A70323089197\n1ZR726A70305907603\n1ZR726A70341562819\t\n1ZR726A70341718820\n1ZR726A70316759637"}]
             */
            $response = $this->json('PATCH', 'home/outbound-order-deliveries/' . $bulkOutboundOrder->id . '/batch-upload-tracking', $body);
            $response->assertStatus(200);
        }
    }

    /**
     * 校验 BatchUploadTracking 显性校验
     * @group outbound-validation
     */
    public function testBatchUploadTrackingRequestValidation()
    {
        $this->hostUserLoginBefore();
        // 测试无效的 `id` - 非整数
        $response = $this->json('PATCH', route('home.outbound-order-deliveries.batch-upload-tracking', [
            'id' => 'invalid-id',  // 非整数
            'tracking_numbers' => '1ZR726A70344019508',
        ]));
        $response->assertStatus(400)
            ->assertJson([
                'message' => 'id 必须是整数',
            ]);

        // 测试 `id` 小于 1
        $response = $this->json('PATCH', route('home.outbound-order-deliveries.batch-upload-tracking', [
            'id' => 0,  // 小于 1
            'tracking_numbers' => '1ZR726A70344019508',
        ]));
        $response->assertStatus(400)
            ->assertJson([
                'message' => 'id 最小值为 1',
            ]);
    }
}
// @codingStandardsIgnoreEnd
