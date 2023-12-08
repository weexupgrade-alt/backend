<?php

namespace Tests\Unit\Jobs\Kafka;

use Tests\TestCase;
use Mockery;
use Mockery\MockInterface;
use App\OutboundOrder;
use App\OrderAddress;
use App\ShippingChannel;
use App\Jobs\Kafka\OutboundOrderLabelWatermarkTimeout;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\Cache;

class OutboundOrderLabelWatermarkTimeoutTest extends TestCase
{
    use DatabaseTransactions;
    use WithFaker;

    public function testQueue()
    {
        \Queue::fake();

        $taskHash = md5('OutboundOrderLabelWatermarkTimeout');

        $data = [
            'taskHash' => $taskHash,
            'fileUrls' => [
                'http://www.baidu.com',
                'http://www.google.com',
            ],
        ];

        OutboundOrderLabelWatermarkTimeout::dispatch($data);

        \Queue::assertPushed(OutboundOrderLabelWatermarkTimeout::class, function ($job) use ($taskHash) {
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
            $mock->shouldReceive('getChargeNames')->withAnyArgs()->andReturn([
                [
                    'key' => 'CHARGE_NAME_SHIPPING',
                    'chinese_name' => 'CHARGE_NAME_SHIPPING',
                    'name' => 'CHARGE_NAME_SHIPPING',
                ]
            ]);
        });

        $order = factory(OutboundOrder::class)->create([
            'shipping_channel_key' => 'UPS_GRD',
        ]);
        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id
        ]);
        $shippingChannel = Mockery::mock(ShippingChannel::class, function (MockInterface $mock) {
            $mock->shouldReceive('getLabel')->once()->andReturn([
                'labelUrl' => $this->faker->word(),
                'trackingNumber' => $this->faker->word(),
            ]);
        });
        $this->setPrivateValue($order, 'api', $shippingChannel);


        $order->runEvent('confirm');

        $this->assertEquals(OutboundOrder::STATE_ACCOUNTING_INVENTORY, $order->currentState());


        $data = [
            'ids' => $order->id,
            'result' => [
                'files' => [
                    [
                        'oss' => 'http://www.baidu.com',
                    ]
                ],
            ]
        ];

        $order->meta = [
            'origin_label' => $order->getAttributes()['label_image_url']
        ];
        $order->save();

        $job = new OutboundOrderLabelWatermarkTimeout($data);
        $code = $job->handle();

        $this->assertEquals($code, -2);
        $order->refresh();
        $this->assertEquals(OutboundOrder::STATE_DRAFT, $order->currentState());
    }


    /**
     * 测试订单不存在
     */
    public function testOrderNotExists()
    {
        $data = [
            'ids' => 2, //不存在的订单ID
        ];
        $job = new OutboundOrderLabelWatermarkTimeout($data);
        $code = $job->handle();
        $this->assertEquals($code, -1);
    }

    /**
     * 测试订单拿不到锁
     */
    public function testOrderCanNotGetLock()
    {
        $this->mock("user_panel", function ($mock) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
            $mock->shouldReceive('getVendorConfig')->withAnyArgs();
        });
        $data = [
            'ids' => 2, //不存在的订单ID
        ];
        Cache::lock('OutboundOrderLabelWatermarkLock' . $data['ids'], 20)->get();

        $job = new OutboundOrderLabelWatermarkTimeout($data);
        $return = $job->handle();
        $this->assertEquals(-5, $return);
    }

    /**
     * 测试抛出异常
     */
    public function testException()
    {
        $data = [
            'ids' => 'exception',
        ];
        $job = new OutboundOrderLabelWatermarkTimeout($data);
        $code = $job->handle();
        $this->assertEquals($code, -6);
    }
}
