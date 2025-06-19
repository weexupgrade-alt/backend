<?php

namespace Tests\Unit\Jobs\Kafka;

use App\Jobs\Kafka\OutboundOrderLabelWatermarkTimeout;
use App\OrderAddress;
use App\OutboundOrder;
use App\ShippingChannel;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\Cache;
use Mockery;
use Mockery\MockInterface;
use Tests\TestCase;

// @codingStandardsIgnoreStart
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


        $order->runEvent('confirming');

        $this->assertEquals(OutboundOrder::STATE_WAITING_FOR_SORT, $order->currentState());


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
        $this->expectExceptionMessage('打水印失败，未获取到锁，取消处理，错误订单：' . $order->id);
        $job = new OutboundOrderLabelWatermarkTimeout($data);
        $job->handle();
    }

    /**
     * 测试重试
     */
    public function testRetry()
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


        $order->runEvent('confirming');

        $this->assertEquals(OutboundOrder::STATE_WAITING_FOR_SORT, $order->currentState());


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
        $this->expectExceptionMessage('打水印失败，未获取到锁，取消处理，错误订单：' . $order->id);
        $job = new OutboundOrderLabelWatermarkTimeout($data);
        $job->handle();
        $this->assertStringContainsString(
            '重新发送打水印请求', // @codingStandardsIgnoreLine
            file_get_contents(storage_path('logs/kafka_outbound_order_watermark_timeout.log'))
        );
        $retryTimes = Cache::get('outbound_order_watermark_timeout_retry_times_' . $order->orderId);
        $this->assertEquals(1, $retryTimes);

        $order->refresh();
        //重试打水印时，订单状态不变
        $this->assertEquals(OutboundOrder::STATE_WAITING_FOR_SORT, $order->currentState());
    }

    /**
     * 测试重试
     */
    public function testRetry2()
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


        $order->runEvent('confirming');

        $this->assertEquals(OutboundOrder::STATE_WAITING_FOR_SORT, $order->currentState());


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
        try {
            $job = new OutboundOrderLabelWatermarkTimeout($data);
            $job->handle();
        } catch (\Throwable $e) {
        }
        $this->assertStringContainsString(
            '重新发送打水印请求', // @codingStandardsIgnoreLine
            file_get_contents(storage_path('logs/kafka_outbound_order_watermark_timeout.log'))
        );
        $retryTimes = Cache::get('outbound_order_watermark_timeout_retry_times_' . $order->orderId);
        $this->assertEquals(1, $retryTimes);

        $order->refresh();
        //重试打水印时，订单状态不变
        $this->assertEquals(OutboundOrder::STATE_WAITING_FOR_SORT, $order->currentState());
    }

    /**
     * 测试回滚为草稿
     */
    public function testRollback()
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


        $order->runEvent('confirming');

        $this->assertEquals(OutboundOrder::STATE_WAITING_FOR_SORT, $order->currentState());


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

        Cache::put('outbound_order_watermark_timeout_retry_times_' . $order->orderId, 5, 10);

        $this->expectExceptionMessage('打水印失败，重试上限，回滚为草稿，错误订单：' . $order->orderId);
        $job = new OutboundOrderLabelWatermarkTimeout($data);
        $job->handle();
    }

    public function testRollback2()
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


        $order->runEvent('confirming');

        $this->assertEquals(OutboundOrder::STATE_WAITING_FOR_SORT, $order->currentState());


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

        Cache::put('outbound_order_watermark_timeout_retry_times_' . $order->orderId, 5, 10);

        try {
            $job = new OutboundOrderLabelWatermarkTimeout($data);
            $job->handle();
        } catch (\Throwable $e) {
        }

        $this->assertStringContainsString(
            '回滚为草稿',
            file_get_contents(storage_path('logs/kafka_outbound_order_watermark_timeout.log'))
        );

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
        $this->expectExceptionMessage('未找到订单:2');
        $job = new OutboundOrderLabelWatermarkTimeout($data);
        $job->handle();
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
        $this->expectExceptionMessage('打水印失败，未获取到锁，取消处理，错误订单：2');
        $job = new OutboundOrderLabelWatermarkTimeout($data);
        $job->handle();
    }

    /**
     * 测试抛出异常
     */
    public function testException()
    {
        $data = [
            'ids' => 'exception',
        ];
        $this->expectExceptionMessage('出库订单打水印超时检查出错');
        $job = new OutboundOrderLabelWatermarkTimeout($data);
        $job->handle();
    }

    /**
     * 测试订单已经是草稿状态时，无需重试
     * @group ka
     */
    public function testOrderIsDraft()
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

        $data = [
            'ids' => $order->id,
            'result' => [
                'files' => [],
            ],
        ];
        // 抛异常
        $this->expectExceptionMessage("打水印失败，订单状态为草稿，取消处理，错误订单：" . $order->orderId);
        $job = new OutboundOrderLabelWatermarkTimeout($data);
        $job->handle();
    }
}
// @codingStandardsIgnoreEnd
