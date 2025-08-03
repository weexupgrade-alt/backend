<?php

namespace Tests\Feature\Http\Controllers\Bulk;

use App\OutboundOrder;
use App\OutboundOrderDeliveryBox;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\FeatureTestCase;

// @codingStandardsIgnoreStart
/**
 * original_file = /www/zipto/app/Http/Controllers/Bulk/OutboundOrderDeliveryBoxesController.php
 */
class OutboundOrderDeliveryBoxesControllerTest extends FeatureTestCase
{
    use DatabaseTransactions;


    /**
     * @return void
     */
    public function testBatchLabels()
    {
        $this->hostUserLoginBefore();
        $bulkOutboundOrder = factory(Outboundorder::class)->create([
            'user_id' => 80000,
        ]);
        $bulkOutboundOrderDeliveryBox = factory(OutboundOrderDeliveryBox::class)->create([
            'order_id' => $bulkOutboundOrder->id,
        ]);
        $bodyList = array(
            0 =>
                array(
                    'labels' =>
                        array(
                            0 =>
                                array(
                                    'tracking' => $bulkOutboundOrderDeliveryBox->tracking_no,
                                    'label_image_url' => 'label-of-pdfs/2023/04/777659db-1b89-4ad1-afa3-9ec10e4b6606',
                                ),
                        ),
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /bulk-service/outbound-order-delivery-boxes/batch-labels
             * method = PATCH
             * body = [{"labels":[{"tracking":"396487062716","label_image_url":"label-of-pdfs\/2023\/04\/777659db-1b89-4ad1-afa3-9ec10e4b6606"},{"tracking":"396488645944","label_image_url":"label-of-pdfs\/2023\/04\/96e3deff-0327-4fae-b71d-7f04670ce229"},{"tracking":"396488646057","label_image_url":"label-of-pdfs\/2023\/04\/d1aeb123-b74d-411a-918b-b9a5c516e393"}]}]
             */
            $response = $this->json('PATCH', 'home/outbound-order-delivery-boxes/batch-labels', $body);
            $response->assertStatus(200);
        }
    }

    /**
     * 批量上传匹配Label 的显性校验
     * @group outbound-validation
     */
    public function testInvalidBatchLabelsValidation()
    {
        $this->hostUserLoginBefore();
        $bulkOutboundOrder = factory(Outboundorder::class)->create([
            'user_id' => 80000,
        ]);
        factory(OutboundOrderDeliveryBox::class)->create([
            'order_id' => $bulkOutboundOrder->id,
        ]);

        $invalidBodyList = [
            [
                'labels' => [
                    [
                        'tracking' => 'invalid-tracking-@123', // Invalid tracking
                        'label_image_url' => 'invalid/url',   // Invalid URL
                    ],
                ],
            ],
        ];

        foreach ($invalidBodyList as $body) {
            $response = $this->json('PATCH', 'home/outbound-order-delivery-boxes/batch-labels', $body);

            $response->assertStatus(400);
            $response->assertJson([
                'message' => 'labels.0.tracking 格式是无效的',
            ]);
        }
    }

    /**
     * @return void
     */
    public function testUpdate()
    {
        $this->hostUserLoginBefore();
        $bulkOutboundOrder = factory(Outboundorder::class)->create([
            'user_id' => 80000,
            'order_type' => OutboundOrder::TYPE_TRANSFER,
            'state' => OutboundOrder::STATE_FINISHED,
        ]);
        $bulkOutboundOrderDeliveryBox = factory(OutboundOrderDeliveryBox::class)->create([
            'order_id' => $bulkOutboundOrder->id,
        ]);
        $bodyList = array(
            0 =>
                array(
                    'tracking_number' => '1ZR726A70305652950',
                    'label' => null,
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /bulk-service/outbound-order-delivery-boxes/483686476199104512
             * method = PATCH
             * body = [{"tracking_number":"1ZR726A70305652950","label":null}]
             */
            $response = $this->json('PATCH', 'home/outbound-order-delivery-boxes/' . $bulkOutboundOrderDeliveryBox->id, $body);
            $response->assertStatus(200);
        }
    }
}
// @codingStandardsIgnoreEnd
