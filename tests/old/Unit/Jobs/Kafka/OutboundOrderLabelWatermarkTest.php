<?php

namespace Tests\old\Unit\Jobs\Kafka;

use App\Jobs\Kafka\OutboundOrderLabelWatermark;
use App\OrderAddress;
use App\OutboundOrder;
use App\ShippingChannel;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\Cache;
use Mockery;
use Mockery\MockInterface;
use Tests\old\TestCase;

// @codingStandardsIgnoreStart
class OutboundOrderLabelWatermarkTest extends TestCase
{
    use DatabaseTransactions;
    use WithFaker;

    /**
     * 测试队列
     */
    public function testQueue()
    {
        \Queue::fake();

        $taskHash = md5('OutboundOrderLabelWatermark');

        $data = [
            'taskHash' => $taskHash,
            'fileUrls' => [
                'http://www.baidu.com',
                'http://www.google.com',
            ],
        ];

        OutboundOrderLabelWatermark::dispatch($data);

        \Queue::assertPushedOn('file-service', OutboundOrderLabelWatermark::class);
        \Queue::assertPushed(OutboundOrderLabelWatermark::class, function ($job) use ($taskHash) {
            return $job->data['taskHash'] === $taskHash;
        });
    }

    /**
     * 测试正常
     */
    public function testHandleSuccess()
    {

        $this->mock("user_panel", function ($mock) {
            $mock->shouldReceive('getUser')->withAnyArgs()->andReturn([
                'balance' => 10,
                'credit' => 10,
                'wallets' => [],
            ]);
            $mock->shouldReceive('pushUser')->withAnyArgs();
            $mock->shouldReceive('getVendorConfig')->withAnyArgs();
            $mock->shouldReceive('getChargePackages')->withAnyArgs()->andReturn([]);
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
            $mock->shouldReceive('getLabelInfoForMd5')->once()->andReturn();
        });
        $this->setPrivateValue($order, 'api', $shippingChannel);
        $order->label_watermark_md5 = $this->faker->md5();
        $order->runEvent('confirming');

        // 测试渠道修改后重新打水印
        $data = [
            'ids' => $order->id,
            'orderId' => $order->orderId,
            'scene' => 'change-channel',
            'result' => [
                'files' => [
                    [
                        'oss' => 'http://www.baidu.com',
                    ]
                ],
            ]
        ];
        $job = new OutboundOrderLabelWatermark(json_decode(json_encode($data)));
        $code = $job->handle();
        $this->assertEquals(0, $code);
        // 订单状态变成待分拣：
        $this->assertEquals(OutboundOrder::STATE_WAITING_FOR_SORT, $order->refresh()->currentState());

        // 检查 label_change_logs 是否保存
        $this->assertDatabaseHas('label_change_logs', [
            'orderable_id' => $order->id,
            'orderable_type' => OutboundOrder::class,
            'change_type' => 'watermark',
            'label_image_url' => $order->getRawOriginal('label_image_url'),
            'label_md5' => $order->label_watermark_md5,
        ]);

        // 测试订单由草稿进行确认时打水印
        $order->label_watermark_md5 = $this->faker->md5();
        $data = [
            'ids' => $order->id,
            'orderId' => $order->orderId,
            'scene' => 'confirm',
            'result' => [
                'files' => [
                    [
                        'oss' => 'http://www.baidu.com',
                    ]
                ],
            ]
        ];

        $job = new OutboundOrderLabelWatermark(json_decode(json_encode($data)));
        $code = $job->handle();
        $this->assertEquals(0, $code);
        $this->assertStringContains($data['result']['files'][0]['oss'], $order->fresh()->getAttribute('label_image_url'));
        $this->assertEquals(OutboundOrder::STATE_WAITING_FOR_SORT, $order->refresh()->currentState());

        // 检查 label_change_logs 是否保存
        $this->assertDatabaseHas('label_change_logs', [
            'orderable_id' => $order->id,
            'orderable_type' => OutboundOrder::class,
            'change_type' => 'watermark',
            'label_image_url' => $order->getRawOriginal('label_image_url'),
            'label_md5' => $order->label_watermark_md5,
        ]);
    }

    /**
     * 测试无需label的渠道
     */
    public function testHandleWhenLabelNotRequired()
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
            'shipping_channel_key' => 'PAC_SS',
            'label_image_url' => null
        ]);
        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id
        ]);

        // 无需打水印
        $this->assertEquals(false, $order->labelImageWatermarkByKafka('confirm'));
        // 运行确认后不会获取label
        $order->runEvent('confirming');
        // 没有label
        $this->assertEquals(null, $order->label_image_url);
        // 当前渠道无需label
        $this->assertEquals(false, $order->isShippingLabelRequired());
        // 在afterConfirm中判断无需label，则会直接进入下一步的确认状态
        $this->assertEquals(OutboundOrder::STATE_WAITING_FOR_SORT, $order->refresh()->currentState());
    }

    /**
     * 测试文件服务出错
     */
    public function testFileServiceError()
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
            $mock->shouldReceive('getLabelInfoForMd5')->once()->andReturn();
        });
        $this->setPrivateValue($order, 'api', $shippingChannel);
        $order->runEvent('confirming');

        // 测试修改渠道时打水印失败
        $data = [
            'error' => '修改渠道打水印出错',
            'ids' => $order->id,
            'orderId' => $order->orderId,
            'scene' => 'change-channel',
            'result' => [
                'files' => [
                    [
                        'oss' => 'http://www.baidu.com',
                    ]
                ],
            ]
        ];
        $job = new OutboundOrderLabelWatermark(json_decode(json_encode($data)));
        $code = $job->handle();
        $this->assertEquals(-6, $code);
        // 订单状态不会变化
        $this->assertEquals(OutboundOrder::STATE_WAITING_FOR_SORT, $order->refresh()->currentState());

        // 测试订单由草稿进行确认时打水印失败
        $data = [
            'error' => '确认订单打水印出错',
            'ids' => $order->id,
            'orderId' => $order->orderId,
            'scene' => 'confirm',
            'result' => [
                'files' => [
                    [
                        'oss' => 'http://www.baidu.com',
                    ]
                ],
            ]
        ];

        $job = new OutboundOrderLabelWatermark(json_decode(json_encode($data)));
        $code = $job->handle();
        $this->assertEquals(-6, $code);
        // 订单回滚为草稿
        $this->assertEquals(OutboundOrder::STATE_DRAFT, $order->refresh()->currentState());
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
            'ids' => 2, //不存在的订单ID
            'orderId' => 1,
            'scene' => 'confirm',
        ];
        $job = new OutboundOrderLabelWatermark(json_decode(json_encode($data)));
        $return = $job->handle();
        $this->assertEquals(-3, $return);
    }

    /**
     * 测试订单状态错误
     */
    public function testOrderStateError()
    {

        $this->mock("user_panel", function ($mock) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
            $mock->shouldReceive('getVendorConfig')->withAnyArgs();
        });

        $order = factory(OutboundOrder::class)->create([
            'state' => 'draft',
            'shipping_channel_key' => 'PAC_SS',
        ]);

        $data = [
            'ids' => $order->id,
            'orderId' => $order->orderId,
            'scene' => 'confirm'
        ];
        $job = new OutboundOrderLabelWatermark(json_decode(json_encode($data)));
        $return = $job->handle();
        $this->assertEquals(-4, $return);
        $this->assertEquals('打水印失败，订单状态未确认，取消处理，错误订单："' . $order->id . '"', $order->refresh()->async_error);
    }

    private function assertStringContains($needle, $haystack)
    {
        $this->assertMatchesRegularExpression('/' . preg_quote($needle, '/') . '/', $haystack);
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
            'orderId' => 1,
            'scene' => 'confirm'
        ];
        Cache::lock('OutboundOrderLabelWatermarkLock' . $data['ids'], 20)->get();

        $job = new OutboundOrderLabelWatermark(json_decode(json_encode($data)));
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
            'orderId' => 'exception'
        ];
        $job = new OutboundOrderLabelWatermark(json_decode(json_encode($data)));
        $code = $job->handle();
        $this->assertEquals($code, -6);
    }
}
// @codingStandardsIgnoreEnd
