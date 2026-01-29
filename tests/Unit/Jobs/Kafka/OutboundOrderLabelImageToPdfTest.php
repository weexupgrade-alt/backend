<?php

namespace Tests\Unit\Jobs\Kafka;

use App\Jobs\Kafka\OutboundOrderLabelImageToPdf;
use App\OrderAddress;
use App\Warehouse;
use Tests\TestCase;

class OutboundOrderLabelImageToPdfTest extends TestCase
{
    /**
     * 测试队列
     */
    public function testHandleWithQueueSuccess()
    {
        \Queue::fake();

        $taskHash = md5('OutboundOrderLabelImageToPdf');

        $data = [
            'taskHash' => $taskHash,
            'fileUrls' => [
                'http://www.baidu.com',
                'http://www.google.com',
            ],
        ];

        OutboundOrderLabelImageToPdf::dispatch($data);

        \Queue::assertPushedOn('file-service', OutboundOrderLabelImageToPdf::class);
        \Queue::assertPushed(OutboundOrderLabelImageToPdf::class, function ($job) use ($taskHash) {
            return $job->data['taskHash'] === $taskHash;
        });
    }

    /**
     * 测试正常
     */
    public function testHandleSuccess()
    {
        \App\OutboundOrder::unsetEventDispatcher();

        $outboundOrder = factory(\App\OutboundOrder::class)->create([
            'id' => 1,
            'warehouse_id' => 1,
            'label_md5' => '123456',
        ]);
        factory(OrderAddress::class)->create([
            'id' => 1,
            'orderable_id' => $outboundOrder->id,
            'orderable_type' => \App\OutboundOrder::class,
        ]);

        $data = [
            'ids' => $outboundOrder->id,
            'result' => [
                'files' => [
                    [
                        'oss' => 'http://www.baidu.com',
                    ]
                ],
            ],
            'labelMd5Suffix' => $outboundOrder->label_md5,
        ];

        $job = new OutboundOrderLabelImageToPdf(json_decode(json_encode($data)));
        $job->handle();

        $this->assertStringContains($data['result']['files'][0]['oss'], $outboundOrder->fresh()->getAttribute('label_image_url'));

        // 检查 label_change_logs 是否保存
        $outboundOrder->refresh();
        $this->assertDatabaseHas('label_change_logs', [
            'orderable_id' => $outboundOrder->id,
            'orderable_type' => \App\OutboundOrder::class,
            'change_type' => 'getlabel',
            'label_image_url' => $outboundOrder->getRawOriginal('label_image_url'),
            'label_md5' => $outboundOrder->label_md5,
        ]);
    }


    /**
     * 测试订单不存在
     */
    public function testHandleWithOrderNotExists()
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionCode(400);
        $data = [
            'ids' => 2, //不存在的订单ID
        ];
        $job = new OutboundOrderLabelImageToPdf(json_decode(json_encode($data)));
        $job->handle();
    }

    private function assertStringContains($needle, $haystack)
    {
        $this->assertMatchesRegularExpression('/' . preg_quote($needle, '/') . '/', $haystack);
    }
}
