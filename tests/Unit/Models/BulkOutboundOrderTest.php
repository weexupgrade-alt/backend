<?php

namespace Tests\Unit\Models;

use App\BulkOutboundOrder;
use App\BulkOutboundOrderDelivery;
use App\BulkOutboundOrderDeliveryBox;
use App\User;
use App\Warehouse;
use Tests\TestCase;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Queue;
use App\Jobs\Kafka\AdminBulkOutboundOrderMarkBarcodes;
use Mockery\MockInterface;

class BulkOutboundOrderTest extends TestCase
{
    use DatabaseTransactions;

    /**
     * 渠道不需要打水印
     */
    public function testmarkBarcodesToPDFByKafkaCanNotMarkBarcodes()
    {
        $bulkOutboundOrder = factory(BulkOutboundOrder::class)->make([
            'type' => BulkOutboundOrder::TYPE_TRANSFER,
            'user_id' => 80000,
        ]);

        // 不需要打水印
        $canMarkBarcodes = $bulkOutboundOrder->canMarkBarcodes();

        $this->assertFalse($canMarkBarcodes);

        $result = $bulkOutboundOrder->markBarcodesToPDFByKafka();

        $this->assertEquals(-1, $result);

        $bulkOutboundOrder->type = BulkOutboundOrder::TYPE_BILL_TO_THIRD;

        //需要打水印，但没有箱子
        $canMarkBarcodes = $bulkOutboundOrder->canMarkBarcodes();

        $this->assertTrue($canMarkBarcodes);

        $result = $bulkOutboundOrder->markBarcodesToPDFByKafka();
        $this->assertEquals(0, $result);
    }

    public function testmarkBarcodesToPDFByKafkaWithBox()
    {

        Queue::fake();

        $userInfo = [];

        $this->mock('user_panel', function (MockInterface $mock) use ($userInfo) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
        });

        $user = factory(User::class)->create();

        $bulkOutboundOrder = factory(BulkOutboundOrder::class)->create([
            'type' => BulkOutboundOrder::TYPE_BILL_TO_THIRD,
            'user_id' => $user->id,
        ]);

        $delivery = factory(BulkOutboundOrderDelivery::class)->create([
            'order_id' => $bulkOutboundOrder->id,
        ]);

        $box = factory(BulkOutboundOrderDeliveryBox::class)->create([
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
     * 没有箱子的情况
     */
    public function testmarkBarcodesToPDFByKafkaWithoutBox()
    {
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
     * @group Unit/Models
     * @return void
     */
    public function testOrderPrintedSuccess()
    {
        $bulkOutboundOrder = factory(BulkOutboundOrder::class)->make([
            'type' => BulkOutboundOrder::TYPE_CUSTOMER_LABEL,
            'user_id' => 80000,
            'state' => BulkOutboundOrder::STATE_SORTING,
        ]);
        $bulkOutboundOrder->runEvent('finish_sort');
        $this->assertNotNull($bulkOutboundOrder->last_printed_at);
    }
}
