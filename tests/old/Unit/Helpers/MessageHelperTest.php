<?php

namespace Tests\old\Unit\Helpers;

use App\InboundOrder;
use App\Message;
use App\MessageHelper;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Config;
use Tests\old\Unit\UnitTestCase;

class MessageHelperTest extends UnitTestCase
{
    public function testCreateLowerThanStorageMessage()
    {
        MessageHelper::createLowerThanStorageMessage(
            80000,
            'sku',
            2,
            1
        );

        $message = Message::query()->latest()->first()->toArray();
        $this->assertEquals('setting_sku_insufficient', $message['template']);
        $this->assertEquals('80000', $message['recipient_id']);
        $this->assertEquals('user', $message['recipient_type']);
        $this->assertEquals(0, $message['warehouse_id']);
        $this->assertEquals('inventory_reminder', $message['namespace']);
        $this->assertEquals('unread', $message['status']);
        $this->assertNull($message['read_at']);
        $this->assertEquals(json_encode([
            'sku' => 'sku',
            'count' => 2,
            'warehouse_id' => 1
        ]), json_encode($message['content']));
    }

    public function testCreateNewSupportTicketReplyMessage()
    {
        MessageHelper::createNewSupportTicketReplyMessage(
            80000,
        );

        $message = Message::query()->latest()->first()->toArray();
        $this->assertEquals('new_support_ticket_reply', $message['template']);
        $this->assertEquals('80000', $message['recipient_id']);
        $this->assertEquals('user', $message['recipient_type']);
        $this->assertEquals(0, $message['warehouse_id']);
        $this->assertEquals('support', $message['namespace']);
        $this->assertEquals('unread', $message['status']);
        $this->assertNull($message['read_at']);
        $this->assertEquals(json_encode([
            'user_id' => 80000,
        ]), json_encode($message['content']));
    }

    public function testCreateEntryReceivedMessages()
    {
        MessageHelper::createEntryReceivedMessages(
            80000,
            123,
            1
        );

        $message = Message::query()->latest()->first()->toArray();
        $this->assertEquals('entry_received', $message['template']);
        $this->assertEquals('80000', $message['recipient_id']);
        $this->assertEquals('user', $message['recipient_type']);
        $this->assertEquals('1', $message['warehouse_id']);
        $this->assertEquals('inbound', $message['namespace']);
        $this->assertEquals('unread', $message['status']);
        $this->assertNull($message['read_at']);
        $this->assertEquals(json_encode([
            'entry_id' => 123,
        ]), json_encode($message['content']));
    }

    public function testCreateBulkOutboundOrderSubBoxMessage()
    {
        MessageHelper::createBulkOutboundOrderSubBoxMessage(
            80000,
            123,
            1
        );

        $message = Message::query()->latest()->first()->toArray();
        $this->assertEquals('bulk_order_sub_box_processed', $message['template']);
        $this->assertEquals('80000', $message['recipient_id']);
        $this->assertEquals('user', $message['recipient_type']);
        $this->assertEquals('1', $message['warehouse_id']);
        $this->assertEquals('outbound', $message['namespace']);
        $this->assertEquals('unread', $message['status']);
        $this->assertNull($message['read_at']);
        $this->assertEquals(json_encode([
            'order_id' => 123,
        ]), json_encode($message['content']));
    }

    public function testCreateReturnPlanErrorCreatedMessage()
    {
        MessageHelper::createReturnPlanErrorCreatedMessage(
            80000,
            123,
            1
        );

        $message = Message::query()->latest()->first()->toArray();
        $this->assertEquals('return_plan_error_created', $message['template']);
        $this->assertEquals('80000', $message['recipient_id']);
        $this->assertEquals('user', $message['recipient_type']);
        $this->assertEquals('1', $message['warehouse_id']);
        $this->assertEquals('change_notification', $message['namespace']);
        $this->assertEquals('unread', $message['status']);
        $this->assertNull($message['read_at']);
        $this->assertEquals(json_encode([
            'entry_id' => 123,
        ]), json_encode($message['content']));
    }

    public function testCreateBulkOutboundOrderShippedMessage()
    {
        MessageHelper::createBulkOutboundOrderShippedMessage(
            80000,
            123,
            1
        );

        $message = Message::query()->latest()->first()->toArray();
        $this->assertEquals('bulk_order_shipped', $message['template']);
        $this->assertEquals('80000', $message['recipient_id']);
        $this->assertEquals('user', $message['recipient_type']);
        $this->assertEquals('1', $message['warehouse_id']);
        $this->assertEquals('outbound', $message['namespace']);
        $this->assertEquals('unread', $message['status']);
        $this->assertNull($message['read_at']);
        $this->assertEquals(json_encode([
            'order_id' => 123,
        ]), json_encode($message['content']));
    }

    public function testCreateBulkOutboundOrderReadyShippedMessage()
    {
        MessageHelper::createBulkOutboundOrderReadyShippedMessage(
            80000,
            123,
            50,
            100,
            1
        );

        $message = Message::query()->latest()->first()->toArray();
        $this->assertEquals('bulk_order_reay_to_shipping', $message['template']);
        $this->assertEquals('80000', $message['recipient_id']);
        $this->assertEquals('user', $message['recipient_type']);
        $this->assertEquals('1', $message['warehouse_id']);
        $this->assertEquals('balance_reminder', $message['namespace']);
        $this->assertEquals('unread', $message['status']);
        $this->assertNull($message['read_at']);
        $this->assertEquals(json_encode([
            'orderId' => 123,
            'userAmount' => 100,
            'orderAmount' => 50,
        ]), json_encode($message['content']));
    }

    public function testSendRewardNotice()
    {
        MessageHelper::sendRewardNotice(
            80000,
        );

        $message = Message::query()->latest()->first()->toArray();
        $this->assertEquals('send_reward', $message['template']);
        $this->assertEquals('80000', $message['recipient_id']);
        $this->assertEquals('user', $message['recipient_type']);
        $this->assertEquals('0', $message['warehouse_id']);
        $this->assertEquals('main', $message['namespace']);
        $this->assertEquals('unread', $message['status']);
        $this->assertNull($message['read_at']);
        $this->assertEquals(json_encode([]), json_encode($message['content']));
    }

    public function testSendSupportNotice()
    {
        MessageHelper::sendSupportNotice(
            80000,
        );

        $message = Message::query()->latest()->first()->toArray();
        $this->assertEquals('support_notice', $message['template']);
        $this->assertEquals('80000', $message['recipient_id']);
        $this->assertEquals('user', $message['recipient_type']);
        $this->assertEquals('0', $message['warehouse_id']);
        $this->assertEquals('support', $message['namespace']);
        $this->assertEquals('unread', $message['status']);
        $this->assertNull($message['read_at']);
        $this->assertEquals(json_encode([]), json_encode($message['content']));
    }

    public function testSendArrearageNotice()
    {
        MessageHelper::sendArrearageNotice(
            80000,
            'abc',
        );

        $message = Message::query()->latest()->first()->toArray();
        $this->assertEquals('arrearage_notice', $message['template']);
        $this->assertEquals('80000', $message['recipient_id']);
        $this->assertEquals('user', $message['recipient_type']);
        $this->assertEquals('0', $message['warehouse_id']);
        $this->assertEquals('main', $message['namespace']);
        $this->assertEquals('unread', $message['status']);
        $this->assertNull($message['read_at']);
        $this->assertEquals(json_encode([
            'message' => 'abc',
        ]), json_encode($message['content']));
    }

    public function testCreateReturnPlanProcessedMessage()
    {
        MessageHelper::createReturnPlanProcessedMessage(
            80000,
            123,
            1
        );

        $message = Message::query()->latest()->first()->toArray();
        $this->assertEquals('return_plan_processed', $message['template']);
        $this->assertEquals('80000', $message['recipient_id']);
        $this->assertEquals('user', $message['recipient_type']);
        $this->assertEquals('1', $message['warehouse_id']);
        $this->assertEquals('inbound', $message['namespace']);
        $this->assertEquals('unread', $message['status']);
        $this->assertNull($message['read_at']);
        $this->assertEquals(json_encode([
            'plan_id' => 123,
        ]), json_encode($message['content']));
    }

    public function testNotifyShippingChannelChanged()
    {
        MessageHelper::notifyShippingChannelChanged(
            80000,
            123,
            321,
            1
        );

        $message = Message::query()->latest()->first()->toArray();
        $this->assertEquals('shipping_channel_changed', $message['template']);
        $this->assertEquals('80000', $message['recipient_id']);
        $this->assertEquals('user', $message['recipient_type']);
        $this->assertEquals('1', $message['warehouse_id']);
        $this->assertEquals('change_notification', $message['namespace']);
        $this->assertEquals('unread', $message['status']);
        $this->assertNull($message['read_at']);
        $this->assertEquals(json_encode([
            'order_id' => 123,
            'tracking' => 321,
        ]), json_encode($message['content']));
    }

    public function testNotifyEntryCreated()
    {
        // 重新定义环境
        $app = app();
        $app->detectEnvironment(function () {
            return 'testModel';
        });

        $entry = factory(InboundOrder::class)->create();
        MessageHelper::notifyEntryCreated(
            $entry,
        );

        $message = Message::query()->latest()->first()->toArray();
        $this->assertEquals('user_create_entry', $message['template']);
        $this->assertEquals('1', $message['recipient_id']);
        $this->assertEquals('admin', $message['recipient_type']);
        $this->assertEquals($entry->warehouse_id, $message['warehouse_id']);
        $this->assertEquals('inbound', $message['namespace']);
        $this->assertEquals('unread', $message['status']);
        $this->assertNull($message['read_at']);
        $this->assertEquals(json_encode([
            'user_id' => $entry->user_id,
            'entry_id' => $entry->entryId,
        ]), json_encode($message['content']));
    }

    public function testNotifyReturnEntryCreated()
    {
        // 重新定义环境
        $app = app();
        $app->detectEnvironment(function () {
            return 'testModel';
        });

        $entry = factory(InboundOrder::class)->create();
        MessageHelper::notifyReturnEntryCreated(
            $entry,
        );

        $message = Message::query()->orderByDesc('id')->first()->toArray();
        $this->assertEquals('user_create_return_plan', $message['template']);
        $this->assertEquals('1', $message['recipient_id']);
        $this->assertEquals('admin', $message['recipient_type']);
        $this->assertEquals($entry->warehouse_id, $message['warehouse_id']);
        $this->assertEquals('inbound', $message['namespace']);
        $this->assertEquals('unread', $message['status']);
        $this->assertNull($message['read_at']);
        $this->assertEquals(json_encode([
            'plan_id' => $entry->entryId,
            'user_id' => $entry->user_id,
        ]), json_encode($message['content']));
    }

    public function testNotifyUserDiscardRequest()
    {
        // 重新定义环境
        $app = app();
        $app->detectEnvironment(function () {
            return 'testModel';
        });

        MessageHelper::notifyUserDiscardRequest(
            80000,
            'barcode',
            2,
            1
        );

        $message = Message::query()->orderByDesc('id')->first()->toArray();
        $this->assertEquals('user_bulk_discard', $message['template']);
        $this->assertEquals('1', $message['recipient_id']);
        $this->assertEquals('admin', $message['recipient_type']);
        $this->assertEquals(1, $message['warehouse_id']);
        $this->assertEquals('change_notification', $message['namespace']);
        $this->assertEquals('unread', $message['status']);
        $this->assertNull($message['read_at']);
        $this->assertEquals(json_encode([
            'count' => 2,
            'user_id' => 80000,
            'bar_code' => 'barcode',
        ]), json_encode($message['content']));
    }

    public function testNotifyUserCommodityDiscardRequest()
    {
        // 重新定义环境
        $app = app();
        $app->detectEnvironment(function () {
            return 'testModel';
        });

        MessageHelper::notifyUserCommodityDiscardRequest(
            80000,
            'barcode',
            2,
            1
        );

        $message = Message::query()->orderByDesc('id')->first()->toArray();
        $this->assertEquals('user_commodity_discard', $message['template']);
        $this->assertEquals('1', $message['recipient_id']);
        $this->assertEquals('admin', $message['recipient_type']);
        $this->assertEquals(1, $message['warehouse_id']);
        $this->assertEquals('change_notification', $message['namespace']);
        $this->assertEquals('unread', $message['status']);
        $this->assertNull($message['read_at']);
        $this->assertEquals(json_encode([
            'count' => 2,
            'user_id' => 80000,
            'bar_code' => 'barcode',
        ]), json_encode($message['content']));
    }

    public function testNotifyCountRequestCreated()
    {
        // 重新定义环境
        $app = app();
        $app->detectEnvironment(function () {
            return 'testModel';
        });

        $entry = factory(InboundOrder::class)->create();
        MessageHelper::notifyCountRequestCreated(
            $entry,
        );

        $message = Message::query()->orderByDesc('id')->first()->toArray();
        $this->assertEquals('user_create_count_request', $message['template']);
        $this->assertEquals('1', $message['recipient_id']);
        $this->assertEquals('admin', $message['recipient_type']);
        $this->assertEquals($entry->warehouse_id, $message['warehouse_id']);
        $this->assertEquals('inbound', $message['namespace']);
        $this->assertEquals('unread', $message['status']);
        $this->assertNull($message['read_at']);
        $this->assertEquals(json_encode([
            'user_id' => $entry->user_id,
            'entry_id' => $entry->entryId,
        ]), json_encode($message['content']));
    }
}
