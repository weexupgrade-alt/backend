<?php

namespace Tests\Commands\Ones\Release;

use App\Commodity;
use App\Message;
use App\MessageHelper;
use Tests\FeatureTestCase;

class HandleMessageOrderOnHistoryTest extends FeatureTestCase
{
    public function setUp(): void
    {
        parent::setUp();
        $this->mockUserPanel();
    }

    public function testHandle()
    {
        $orderId = 'A345345345';
        // 整理一下数据
        MessageHelper::createEntryReceivedMessages(
            80000,
            $orderId,
            1
        );
        $message = Message::query()->first();
        $message->order_no = null;
        $message->save();

        // 执行脚本
        $this->artisan('one:release:message:handle-message-order-on-history-data --type=1');

        $message = Message::query()->first();
        $this->assertEquals($orderId, $message->order_no);
    }

    public function testHandle2()
    {
        // 清理遗留数据
        Message::query()->delete();

        $commodity = factory(Commodity::class)->create();
        // 换个类型试下， 看看能否写入
        MessageHelper::doSendMessage('client_commodity_change_type', 80000, [
            'type' => 'abc',
            'status' => '已完成',
            'warehouse' => 'IL1',
            'sku' => $commodity->SKU,
            'barCode' => $commodity->barCode,
            'count' => 2,
        ], 'user');

        $message = Message::query()->first();
        $message->SKU = null;
        $message->barcode = null;
        $message->save();

        // 执行脚本
        $this->artisan('one:release:message:handle-message-order-on-history-data --type=1');

        $message = Message::query()->first();
        $this->assertEquals($commodity->SKU, $message->SKU);
        $this->assertEquals($commodity->barCode, $message->barcode);
    }
}
