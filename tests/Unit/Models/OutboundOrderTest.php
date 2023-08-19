<?php

namespace Tests\Unit\Models;

use Database\Seeders\TestingSeeder;
use Mockery;
use Tests\TestCase;
use Mockery\MockInterface;
use Illuminate\Foundation\Testing\WithFaker;
use App\Jobs\Kafka\OutboundOrderLabelImageToPdf;
use App\Jobs\Kafka\OutboundOrderLabelWatermark;
use Illuminate\Foundation\Testing\DatabaseTransactions;

class OutboundOrderTest extends TestCase
{
    use DatabaseTransactions;
    use WithFaker;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
    }

    /**
     * @return void
     */
    public function testGetLabel()
    {
        $this->mock("user_panel", function ($mock) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
            $mock->shouldReceive('getVendorConfig')->withAnyArgs();
            $mock->shouldReceive('getChargeNames')->withAnyArgs()->andReturn([
                [
                    'key' => 'CHARGE_NAME_SHIPPING',
                    'chinese_name' => '测试费用',
                ]
            ]);
        });
        $outboundOrder = factory(\App\OutboundOrder::class)->create([
            'id' => 3,
            'warehouse_id' => 1,
        ]);

        $shippingChannel = Mockery::mock(ShippingChannel::class, function (MockInterface $mock) {
            $mock->shouldReceive('getLabel')->once()->andReturn([
                'labelUrl' => $this->faker->word(),
                'trackingNumber' => $this->faker->word(),
            ]);
        });
        $this->setPrivateValue($outboundOrder, 'api', $shippingChannel);

        $return =  $outboundOrder->getLabel();

        $this->assertEquals($return, true);
    }

    public function testLabelImageToPdfByKafkaReturnFalseWhenIsUserDefinedChannelOrderReturnTrue()
    {
        $this->mock("user_panel", function ($mock) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
            $mock->shouldReceive('getVendorConfig')->withAnyArgs();
        });

        \App\OutboundOrder::unsetEventDispatcher();

        $outboundOrder = factory(\App\OutboundOrder::class)->create([
            'id' => 3,
            'warehouse_id' => 1,
            'shipping_channel_key' => 'PAC_SS'
        ]);

        $this->assertEquals($outboundOrder->isUserDefinedChannelOrder(), true);

        $this->assertEquals($outboundOrder->labelImageToPdfByKafka(), false);
    }

    public function testLabelImageToPdfByKafkaReturnFalseWhenSortImageUrlIsNull()
    {
        $this->mock("user_panel", function ($mock) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
            $mock->shouldReceive('getVendorConfig')->withAnyArgs();
        });

        \App\OutboundOrder::unsetEventDispatcher();

        $outboundOrder = factory(\App\OutboundOrder::class)->create([
            'id' => 4,
            'warehouse_id' => 1,
        ]);

        $this->assertEquals($outboundOrder->sort_image_url, null);

        $this->assertEquals($outboundOrder->labelImageToPdfByKafka(), false);
    }

    public function testLabelImageToPdfByKafkaQueue()
    {
        \Queue::fake();

        $this->mock("user_panel", function ($mock) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
            $mock->shouldReceive('getVendorConfig')->withAnyArgs();
        });

        \App\OutboundOrder::unsetEventDispatcher();

        $outboundOrder = factory(\App\OutboundOrder::class)->create([
            'id' => 5,
            'warehouse_id' => 1,
        ]);

        $outboundOrder->label_image_url = 'http://baidu.com';
        $outboundOrder->save();
        $outboundOrder->labelImageToPdfByKafka();
        \Queue::assertPushedOn('file-service', OutboundOrderLabelImageToPdf::class);
    }

    public function testLabelImageWatermark()
    {
        \Queue::fake();
        $this->mock("user_panel", function ($mock) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
            $mock->shouldReceive('getVendorConfig')->withAnyArgs();
            $mock->shouldReceive('getChargeNames')->withAnyArgs()->andReturn([
                [
                    'key' => 'CHARGE_NAME_SHIPPING',
                    'chinese_name' => '测试费用',
                ]
            ]);
        });

        $outboundOrder = factory(\App\OutboundOrder::class)->create([
            'id' => 6,
            'warehouse_id' => 1,
            'shipping_channel_key' => 'ZIPTO_PS'
        ]);

        $outboundOrder->label_image_url = '/label-of-images/2023/07/label-image-of-8787-O800502209220097';
        $outboundOrder->save();
        $outboundOrder->labelImageWatermarkByKafka();
        \Queue::assertPushedOn('file-service', OutboundOrderLabelWatermark::class);

        //$this->assertEquals($outboundOrder->label_image_url, 'http://baidu.com');
    }

    public function testLabelImageWatermarkIsNull()
    {
        $this->expectExceptionMessage("确认失败，订单未发现label");

        $this->mock("user_panel", function ($mock) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
            $mock->shouldReceive('getVendorConfig')->withAnyArgs();
            $mock->shouldReceive('getChargeNames')->withAnyArgs()->andReturn([
                [
                    'key' => 'CHARGE_NAME_SHIPPING',
                    'chinese_name' => '测试费用',
                ]
            ]);
        });

        $outboundOrder = factory(\App\OutboundOrder::class)->create([
            'id' => 6,
            'warehouse_id' => 1,
            'shipping_channel_key' => 'ZIPTO_PS'
        ]);
        $outboundOrder->label_image_url = null;
        $outboundOrder->save();

        $this->assertEquals($outboundOrder->label_image_url, null);
        $this->assertEquals($outboundOrder->labelImageWatermarkByKafka(), false);
    }
}
