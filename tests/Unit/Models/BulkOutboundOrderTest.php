<?php

namespace Tests\Unit\Models;

use App\BulkOutboundOrder;
use App\Jobs\Kafka\OutboundOrderLabelWatermark;
use App\OutboundOrderDeliveryBox;
use App\Services\Internal\Notify\Feishu;
use App\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Queue;
use Mockery\MockInterface;
use Tests\TestCase;
use Tests\Traits\MockData;

// @codingStandardsIgnoreStart
class BulkOutboundOrderTest extends TestCase
{
    use DatabaseTransactions;
    use MockData;

    public function testmarkBarcodesToPDFByKafkaWithBox()
    {

        Queue::fake();

        $this->mock('user_panel', function (MockInterface $mock) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
            $mock->shouldReceive('getVendorConfig')->withAnyArgs();
        });

        $user = factory(User::class)->create();

        $bulkOutboundOrder = factory(BulkOutboundOrder::class)->create([
            'order_type' => BulkOutboundOrder::TYPE_BILL_TO_THIRD,
            'user_id' => $user->id,
            'label_image_url' => 'label-of-pdf/hello'
        ]);

        $bulkOutboundOrder = BulkOutboundOrder::find($bulkOutboundOrder->id);

        $bulkOutboundOrder->labelImageWatermarkByKafka();
        Queue::assertPushedOn('file-service', OutboundOrderLabelWatermark::class);
    }

    /**
     * 大宗订单运费和自提费不可以同时为0
     */
    public function testBulkOutboundTransferOrderChargeNotify()
    {
        $this->mock("user_panel", function ($mock) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
            $mock->shouldReceive('getVendorConfig')->withAnyArgs();
            $mock->shouldReceive('getUser')->withAnyArgs()->andReturn([
                'balance' => 10,
                'credit' => 10,
                'wallets' => [],
            ]);
            $mock->shouldReceive('pay')->withAnyArgs();
            $mock->shouldReceive('charge')->withAnyArgs();
            $mock->shouldReceive('getVendorConfig')->withAnyArgs();
            $mock->shouldReceive('getOneDiscount')->withAnyArgs();
            $mock->shouldReceive('getChargeNames')->withAnyArgs()->andReturn([
                [
                    'key' => 'CHARGE_NAME_SHIPPING',
                    'chinese_name' => 'CHARGE_NAME_SHIPPING',
                ],
                [
                    'key' => 'CHARGE_NAME_SIGCON',
                    'chinese_name' => 'CHARGE_NAME_SIGCON',
                ],
                [
                    'key' => 'CHARGE_NAME_HANDLE',
                    'chinese_name' => 'CHARGE_NAME_HANDLE',
                ],
                [
                    'key' => 'CHARGE_NAME_PACKING',
                    'chinese_name' => 'CHARGE_NAME_PACKING',
                ],
                [
                    'key' => 'CHARGE_NAME_SERVICE',
                    'chinese_name' => 'CHARGE_NAME_SERVICE',
                ],
                [
                    'key' => 'CHARGE_NAME_FUEL',
                    'chinese_name' => 'CHARGE_NAME_FUEL',
                ],
                [
                    'key' => 'CHARGE_NAME_ADDRESS_REMOTE',
                    'chinese_name' => 'CHARGE_NAME_ADDRESS_REMOTE',
                ],
                [
                    'key' => 'CHARGE_NAME_OVER_LONG',
                    'chinese_name' => 'CHARGE_NAME_OVER_LONG',
                ],
                [
                    'key' => 'CHARGE_NAME_OVER_WEIGHT',
                    'chinese_name' => 'CHARGE_NAME_OVER_WEIGHT',
                ],
                [
                    'key' => 'CHARGE_NAME_OVER_LARGE',
                    'chinese_name' => 'CHARGE_NAME_OVER_LARGE',
                ],
                [
                    'key' => 'CHARGE_NAME_BUSY_SEASON',
                    'chinese_name' => 'CHARGE_NAME_BUSY_SEASON',
                ],
                [
                    'key' => 'CHARGE_NAME_CHANGE_BARCODE',
                    'chinese_name' => 'CHARGE_NAME_CHANGE_BARCODE',
                ],
                [
                    'key' => 'CHARGE_NAME_CATEGORY',
                    'chinese_name' => 'CHARGE_NAME_CATEGORY',
                ],
                [
                    'key' => 'CHARGE_NAME_PICKUP_SELF',
                    'chinese_name' => 'CHARGE_NAME_PICKUP_SELF',
                ],

            ]);
        });

        // mock Fei Shu 通知
        $this->mock(Feishu::class, function ($mock) {
            $mock->shouldReceive('sendNotifyText')->withAnyArgs();
        });

        $user = factory(User::class)->create();

        $bulkOutboundOrder = factory(BulkOutboundOrder::class)->create([
            'order_type' => BulkOutboundOrder::TYPE_TRANSFER,
            'user_id' => $user->id,
            'shipping_channel_key' => 'truck',
        ]);

        $bulkOutboundOrder->state = BulkOutboundOrder::STATE_UNCHARGED;
        $bulkOutboundOrder->save();

        factory(OutboundOrderDeliveryBox::class)->create([
            'order_id' => $bulkOutboundOrder->id,
        ]);

        $bulkOutboundOrder = BulkOutboundOrder::find($bulkOutboundOrder->id);
        $message =  "大宗订单 " . $bulkOutboundOrder->getOrderId() . " 运费与自提费不可同时为0";
        $this->expectExceptionMessage($message);
        $bulkOutboundOrder->charge();
    }


    /**
     * 没有箱子的情况
     */
    public function testmarkBarcodesToPDFByKafkaWithoutBox()
    {
        $this->mock('user_panel', function (MockInterface $mock) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
            $mock->shouldReceive('getVendorConfig')->withAnyArgs();
        });

        // 没有箱子是的正常的， 断言没有异常
        $this->expectNotToPerformAssertions(); // 表示此测试不执行任何断言，如果没有异常抛出则测试通过
        $bulkOutboundOrder = factory(BulkOutboundOrder::class)->make([
            'type' => BulkOutboundOrder::TYPE_BILL_TO_THIRD,
            'label_image_url' => 'label-of-pdf/hello'
        ]);
        $bulkOutboundOrder->labelImageWatermarkByKafka();
    }

    /**
     * 测试订单完成分拣后，是否会更新最后打印时间
     * @test
     * @group Unit/Models/zpczpc
     * @return void
     */
    public function testOrderPrintedSuccess()
    {
        $this->seed(TestingSeeder::class);
        $bulkOutboundOrder = factory(BulkOutboundOrder::class)->make([
            'order_type' => BulkOutboundOrder::TYPE_CUSTOMER_LABEL,
            'user_id' => 80000,
            'state' => BulkOutboundOrder::STATE_SORTING,
        ]);
        $bulkOutboundOrder->runEvent('finish_sort');
        $this->assertNotNull($bulkOutboundOrder->last_printed_at);
    }

    /**
     * 测试大宗订单获取ShippingChannel
     * @test
     * @group Unit/Models
     * @return void
     */
    public function testOrderGetShippingChannel()
    {
        $this->mock('user_panel', function (MockInterface $mock) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
            $mock->shouldReceive('getVendorConfig')->withAnyArgs();
        });
        $bulkOutboundOrder = factory(BulkOutboundOrder::class)->create([
            'type' => BulkOutboundOrder::TYPE_VC,
            'shipping_channel_key' => 'UPS_GRD'
        ]);

        $channel = $bulkOutboundOrder->getShippingChannel();

        $this->assertNotNull($channel);
    }

    /**
     * 测试大宗订单获取 canChangeAddress true
     * @test
     * @group Unit/Models
     * @return void
     */
    public function testTransferOrderCanChangeAddressTrue()
    {
        $this->mock('user_panel', function (MockInterface $mock) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
            $mock->shouldReceive('getVendorConfig')->withAnyArgs();
        });
        $bulkOutboundOrder = factory(BulkOutboundOrder::class)->create([
            'type' => BulkOutboundOrder::TYPE_TRANSFER,
            'order_type' => BulkOutboundOrder::TYPE_TRANSFER,
            'shipping_channel_key' => 'FedEx_GRD'
        ]);
        $bulkOutboundOrder->state = BulkOutboundOrder::STATE_WAITING_FOR_TRACKING;
        $bulkOutboundOrder->save();

        $this->assertTrue($bulkOutboundOrder->canChangeAddress());
    }

    /**
     * 测试大宗订单获取 canChangeAddress false
     * @test
     * @group Unit/Models
     * @return void
     */
    public function testTransferOrderCanChangeAddressFalse()
    {
        $this->mock('user_panel', function (MockInterface $mock) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
            $mock->shouldReceive('getVendorConfig')->withAnyArgs();
        });
        $bulkOutboundOrder = factory(BulkOutboundOrder::class)->create([
            'type' => BulkOutboundOrder::TYPE_TRANSFER,
            'order_type' => BulkOutboundOrder::TYPE_TRANSFER,
            'shipping_channel_key' => 'FedEx_GRD'
        ]);
        $bulkOutboundOrder->state = BulkOutboundOrder::STATE_WAITING_FOR_TRACKING;
        $bulkOutboundOrder->save();

        factory(OutboundOrderDeliveryBox::class)->create([
            'order_id' => $bulkOutboundOrder->id,
            'label_image_url' => 'dsfdsfd'
        ]);

        $this->assertFalse($bulkOutboundOrder->canChangeAddress());
    }
    /**
     * 测试大宗订单PAC_SS渠道保存价格表
     * @test
     * @group Unit/Models
     * @return void
     */
    public function testTransferOrderCustomChannelSavePriceTable()
    {
        $this->mock('user_panel', function (MockInterface $mock) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
            $mock->shouldReceive('getVendorConfig')->withAnyArgs();
            $mock->shouldReceive('getOneDiscount')->withAnyArgs();
            $mock->shouldReceive('getChargeNames')->withAnyArgs()->andReturn($this->getChargeNamesMockData());
            $mock->shouldReceive('pay')->withAnyArgs();
        });
        $bulkOutboundOrder = factory(BulkOutboundOrder::class)->create([
            'type' => BulkOutboundOrder::TYPE_TRANSFER,
            'order_type' => BulkOutboundOrder::TYPE_TRANSFER,
            'shipping_channel_key' => 'PAC_SS',
            'custom_channel' => 1,
        ]);
        $bulkOutboundOrder->state = BulkOutboundOrder::STATE_CHARGING;
        $bulkOutboundOrder->save();
        factory(OutboundOrderDeliveryBox::class)->create([
            'order_id' => $bulkOutboundOrder->id,
            'label_image_url' => 'label_url'
        ]);

        $bulkOutboundOrder->runCharge();
        // 自提渠道
        $this->assertStringContainsString('\u81ea\u63d0\u8d39', $bulkOutboundOrder->getRawOriginal('price_table')); // 自提费
        $this->assertStringContainsString('\u5904\u7406\u8d39', $bulkOutboundOrder->getRawOriginal('price_table')); // 处理费
    }
}
// @codingStandardsIgnoreEnd
