<?php

namespace Tests\old\Unit\Jobs\Kafka;

use App\Jobs\Kafka\OutboundOrderDeliveryBoxLabelImageToPdf;
use App\OrderAddress;
use App\Warehouse;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Queue;
use Tests\old\TestCase;

class OutboundOrderDeliveryBoxLabelImageToPdfTest extends TestCase
{
    use DatabaseTransactions;

    /**
     * 测试队列
     */
    public function testQueue()
    {
        Queue::fake();

        $taskHash = md5('OutboundOrderDeliveryBoxLabelImageToPdf');

        $data = [
            'taskHash' => $taskHash,
            'fileUrls' => [
                'http://www.baidu.com',
                'http://www.google.com',
            ],
        ];

        OutboundOrderDeliveryBoxLabelImageToPdf::dispatch($data);

        Queue::assertPushedOn('file-service', OutboundOrderDeliveryBoxLabelImageToPdf::class);
        Queue::assertPushed(OutboundOrderDeliveryBoxLabelImageToPdf::class, function ($job) use ($taskHash) {
            return $job->data['taskHash'] === $taskHash;
        });
    }

    /**
     * 测试正常
     */
    public function testHandleSuccess()
    {

        $this->mock("user_panel", function ($mock) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
            $mock->shouldReceive('getVendorConfig')->withAnyArgs();
            $mock->shouldReceive('getChargePackages')->withAnyArgs();
            $mock->shouldReceive('getUser')->withAnyArgs()->andReturn([
                'balance' => 10,
                'credit' => 10,
                'wallets' => [],
            ]);
        });

        \App\OutboundOrderDeliveryBox::unsetEventDispatcher();
        \App\OutboundOrder::unsetEventDispatcher();
        \App\OrderAddress::unsetEventDispatcher();

        $outboundOrder = factory(\App\OutboundOrder::class)->create([
            'id' => 1,
            'warehouse_id' => 1,
        ]);
        $box = factory(\App\OutboundOrderDeliveryBox::class)->create([
            'id' => 1,
            'order_id' => $outboundOrder->id,

        ]);
        factory(OrderAddress::class)->create([
            'id' => 1,
            'orderable_id' => $outboundOrder->id,
            'orderable_type' => \App\OutboundOrder::class,
        ]);
        factory(Warehouse::class)->create(['id' => 1]);

        $data = [
            'ids' => $box->id,
            'result' => [
                'files' => [
                    [
                        'oss' => 'http://www.baidu.com',
                    ]
                ],
            ]
        ];

        $job = new OutboundOrderDeliveryBoxLabelImageToPdf(json_decode(json_encode($data)));
        $job->handle();

        $this->assertStringContains($data['result']['files'][0]['oss'], $box->fresh()->getAttribute('label_image_url'));

        // 检查 label_change_logs 是否保存
        $box->refresh();
        $this->assertDatabaseHas('label_change_logs', [
            'orderable_id' => $box->id,
            'orderable_type' => \App\OutboundOrderDeliveryBox::class,
            'change_type' => 'getlabel',
            'label_image_url' => $box->getRawOriginal('label_image_url'),
            'label_md5' => $box->label_md5,
        ]);
    }


    /**
     * 测试箱子存在
     */
    public function testOrderNotExists()
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionCode(400);
        $data = [
            'ids' => 2, //不存在的箱子id
        ];
        $job = new OutboundOrderDeliveryBoxLabelImageToPdf(json_decode(json_encode($data)));
        $job->handle();
    }

    private function assertStringContains($needle, $haystack)
    {
        $this->assertMatchesRegularExpression('/' . preg_quote($needle, '/') . '/', $haystack);
    }
}
