<?php

namespace Tests\Unit\Jobs\Kafka;

use Tests\TestCase;
use App\Jobs\Kafka\AdminBulkOutboundOrderMarkBarcodes;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;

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
        $this->mock("user_panel", function ($mock) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
            $mock->shouldReceive('getVendorConfig')->withAnyArgs();
        });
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
            'label_image_url' => 'http://www.baidu.com',
            'delivery_id' => $delivery->id,
        ]);

        $job = new AdminBulkOutboundOrderMarkBarcodes(json_decode(json_encode($data)));
        $job->handle();

        $this->assertStringContains($data['result']['files'][0]['oss'], $box->refresh()->getAttribute('label_image_url'));
    }


    /**
     * 测试箱子不存在
     */
    public function testBoxNotExists()
    {
        $this->mock("user_panel", function ($mock) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
            $mock->shouldReceive('getVendorConfig')->withAnyArgs();
        });
        $outboundOrder = factory(\App\BulkOutboundOrder::class)->create([
            'id' => 1,
            'state' => 'confirming'
        ]);

        $outboundOrder->state = 'confirming';
        $outboundOrder->save();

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

    /**
     * 测试订单不存在
     */
    public function testOrderNotExists()
    {
        $this->mock("user_panel", function ($mock) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
            $mock->shouldReceive('getVendorConfig')->withAnyArgs();
        });


        $data = [
            'ids' => 2,
            'dataId' => '2', //不存在的订单id
            'orderId' => '2',
            'boxCount' => 1,
        ];
        $job = new AdminBulkOutboundOrderMarkBarcodes(json_decode(json_encode($data)));
        $return = $job->handle();
        $this->assertEquals(-3, $return);
    }

    private function assertStringContains($needle, $haystack)
    {
        $this->assertMatchesRegularExpression('/' . preg_quote($needle, '/') . '/', $haystack);
    }

    /**
     * 测试抛出异常
     */
    public function testException()
    {
        $data = [
            'dataId' => 'exception',
            'orderId' => '',
            'boxCount' => 0,
        ];
        $job = new AdminBulkOutboundOrderMarkBarcodes(json_decode(json_encode($data)));
        $code = $job->handle();
        $this->assertEquals($code, -6);
    }


    /**
     * 测试正常
     */
    public function testNotGetLock()
    {
        $this->mock("user_panel", function ($mock) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
            $mock->shouldReceive('getVendorConfig')->withAnyArgs();
        });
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
            'orderId' => 1,
            'warehouse_id' => 1,
            'state' => 'confirming'
        ]);

        $delivery = factory(\App\BulkOutboundOrderDelivery::class)->create([
            'id' => 1,
            'order_id' => $outboundOrder->id,
        ]);

        $box = factory(\App\BulkOutboundOrderDeliveryBox::class)->create([
            'id' => 1,
            'label_image_url' => 'http://www.baidu.com',
            'delivery_id' => $delivery->id,
        ]);

        Cache::lock('AdminBulkOutboundOrderMarkBarcodesLock' . $outboundOrder->orderId, 20)->get();

        $job = new AdminBulkOutboundOrderMarkBarcodes(json_decode(json_encode($data)));
        $code =  $job->handle();
        $this->assertEquals(-5, $code);
    }
}
