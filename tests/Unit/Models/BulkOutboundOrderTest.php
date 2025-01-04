<?php

namespace Tests\Unit\Models;

use App\BulkOutboundOrder;
use App\Jobs\Kafka\AdminBulkOutboundOrderMarkBarcodes;
use App\OutboundOrderDelivery;
use App\OutboundOrderDeliveryBox;
use App\Services\Notify\Feishu;
use App\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Queue;
use Mockery\MockInterface;
use Tests\TestCase;

class BulkOutboundOrderTest extends TestCase
{
    use DatabaseTransactions;


    public function testmarkBarcodesToPDFByKafkaWithBox()
    {

        Queue::fake();

        $userInfo = [];

        $this->mock('user_panel', function (MockInterface $mock) use ($userInfo) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
            $mock->shouldReceive('getVendorConfig')->withAnyArgs();
        });

        $user = factory(User::class)->create();

        $bulkOutboundOrder = factory(BulkOutboundOrder::class)->create([
            'type' => BulkOutboundOrder::TYPE_BILL_TO_THIRD,
            'user_id' => $user->id,
        ]);

        $delivery = factory(OutboundOrderDelivery::class)->create([
            'order_id' => $bulkOutboundOrder->id,
        ]);

        $box = factory(OutboundOrderDeliveryBox::class)->create([
            'delivery_id' => $delivery->id,
            'label_image_url' => 'http://baidu.com'
        ]);

        $bulkOutboundOrder = BulkOutboundOrder::find($bulkOutboundOrder->id);


        $boxes = $bulkOutboundOrder->deliveryBoxes();

        $this->assertEquals(1, count($boxes));
        $result = $bulkOutboundOrder->markBarcodesToPDFByKafka();
        $this->assertEquals(1, $result);

        Queue::assertPushedOn('file-service', AdminBulkOutboundOrderMarkBarcodes::class);
    }

    /**
     * 大宗订单运费和自提费不可以同时为0
     */
    public function testBulkOutboundTransferOrderChargeNotify()
    {
        $this->mock("user_panel", function ($mock) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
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
        ]);

        $bulkOutboundOrder->state = BulkOutboundOrder::STATE_UNCHARGED;
        $bulkOutboundOrder->save();
        $delivery = factory(OutboundOrderDelivery::class)->create([
            'order_id' => $bulkOutboundOrder->id,
            'shipping_channel_key' => 'truck',
        ]);

        factory(OutboundOrderDeliveryBox::class)->create([
            'delivery_id' => $delivery->id,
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
        $this->expectExceptionMessage("确认失败，未找到订单的箱子信息");
        $bulkOutboundOrder = factory(BulkOutboundOrder::class)->make([
            'type' => BulkOutboundOrder::TYPE_BILL_TO_THIRD,
            'user_id' => 80000,
        ]);

        $boxes = $bulkOutboundOrder->deliveryBoxes();

        $this->assertEquals(0, count($boxes));
        $result = $bulkOutboundOrder->markBarcodesToPDFByKafka();
        $this->assertEquals(0, $result);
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
        ]);
        factory(OutboundOrderDelivery::class)->create([
            'order_id' => $bulkOutboundOrder->id,
            'shipping_channel_key' => null
        ]);
        factory(OutboundOrderDelivery::class)->create([
            'order_id' => $bulkOutboundOrder->id,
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
        ]);
        $bulkOutboundOrder->state = BulkOutboundOrder::STATE_WAITING_FOR_TRACKING;
        $bulkOutboundOrder->save();

        factory(OutboundOrderDelivery::class)->create([
            'order_id' => $bulkOutboundOrder->id,
            'shipping_channel_key' => 'FedEx_GRD'
        ]);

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
        ]);
        $bulkOutboundOrder->state = BulkOutboundOrder::STATE_WAITING_FOR_TRACKING;
        $bulkOutboundOrder->save();

        $delivery = factory(OutboundOrderDelivery::class)->create([
            'order_id' => $bulkOutboundOrder->id,
            'shipping_channel_key' => 'FedEx_GRD'
        ]);

        factory(OutboundOrderDeliveryBox::class)->create([
            'delivery_id' => $delivery->id,
            'label_image_url' => 'dsfdsfd'
        ]);

        $this->assertFalse($bulkOutboundOrder->canChangeAddress());
    }
}
