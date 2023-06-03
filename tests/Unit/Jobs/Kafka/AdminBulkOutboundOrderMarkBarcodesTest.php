<?php

namespace Tests\Unit\Jobs\Kafka;

use Tests\TestCase;
use App\Jobs\Kafka\AdminBulkOutboundOrderMarkBarcodes;
use Illuminate\Foundation\Testing\DatabaseTransactions;

class AdminBulkOutboundOrderMarkBarcodesTest extends TestCase
{
    use DatabaseTransactions;

    /**
     * 测试队列
     */
    public function testQueue()
    {
        \Queue::fake();

        $taskHash = md5('AdminBulkOutboundOrderMarkBarcodes');

        $data = [
            'taskHash' => $taskHash,
            'fileUrls' => [
                'http://www.baidu.com',
                'http://www.google.com',
            ],
        ];

        AdminBulkOutboundOrderMarkBarcodes::dispatch($data);

        \Queue::assertPushedOn('file-service', AdminBulkOutboundOrderMarkBarcodes::class);
        \Queue::assertPushed(AdminBulkOutboundOrderMarkBarcodes::class, function ($job) use ($taskHash) {
            return $job->data['taskHash'] === $taskHash;
        });
    }

    /**
     * 测试正常
     */
    public function testHandle()
    {

        $data = [
            'ids' => 1,
            'result' => [
                'files' => [
                    [
                        'oss' => 'http://www.baidu.com',
                    ]
                ],
            ],
            'dataId' => '1',
            'orderId' => '1',
            'boxCount' => 1,
        ];

        \App\BulkOutboundOrderDeliveryBox::unsetEventDispatcher();

        $outboundOrder = factory(\App\BulkOutboundOrder::class)->create([
            'id' => 1,
            'warehouse_id' => 1,
        ]);

        $delivery = factory(\App\BulkOutboundOrderDelivery::class)->create([
            'id' => 1,
            'order_id' => $outboundOrder->id,
        ]);

        $box = factory(\App\BulkOutboundOrderDeliveryBox::class)->create([
            'id' => 1,
            'label_image_url' => '',
            'delivery_id' => $delivery->id,
        ]);

        $job = new AdminBulkOutboundOrderMarkBarcodes(json_decode(json_encode($data)));
        $job->handle();

        $this->assertStringContains($data['result']['files'][0]['oss'], $box->fresh()->getAttribute('label_image_url'));
    }


    /**
     * 测试箱子不存在
     */
    public function testBoxNutExists()
    {
        $data = [
            'ids' => 2, //不存在的箱子id
            'dataId' => '1',
            'orderId' => '1',
            'boxCount' => 1,

        ];
        $job = new AdminBulkOutboundOrderMarkBarcodes(json_decode(json_encode($data)));
        $return = $job->handle();
        $this->assertEquals(-2, $return);
    }

    private function assertStringContains($needle, $haystack)
    {
        $this->assertMatchesRegularExpression('/' . preg_quote($needle, '/') . '/', $haystack);
    }
}
