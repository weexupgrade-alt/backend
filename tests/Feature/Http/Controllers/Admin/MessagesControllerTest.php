<?php

namespace Tests\Feature\Http\Controllers\Admin;

use App\AdminUser;
use App\Message;
use Tests\FeatureTestCase;
use Tests\Traits\SignIn;

class MessagesControllerTest extends FeatureTestCase
{
    use SignIn;

    public function testIndexWhenNoFilterLimited3Months()
    {
        $recipientId = $this->getAdminRecipientId();

        $messageToday = $this->createMessage([
            'recipient_id' => $recipientId,
        ]);

        $messageAgo = $this->createMessage([
            'recipient_id' => $recipientId,
            'created_at' => now()->subMonths(4),
        ]);

        $response = $this->adminSignIn()->get(route('admin.messages.index'));

        $response->assertSee((string)$messageToday->id)
            ->assertDontSee((string)$messageAgo->id);
    }

    /**
     * SKU/barcode filter should not be limited to the last three months.
     */
    public function testIndexWhenSkuFilterNotLimited3Months()
    {
        $recipientId = $this->getAdminRecipientId();
        $sku = 'MSG-3M-SKU-001';

        $messageToday = $this->createMessage([
            'recipient_id' => $recipientId,
            'SKU' => $sku,
        ]);

        $messageAgo = $this->createMessage([
            'recipient_id' => $recipientId,
            'SKU' => $sku,
            'created_at' => now()->subMonths(4),
        ]);

        $response = $this->adminSignIn()->get(route('admin.messages.index', [
            'multiSkuOrBarCode' => $sku,
        ]));

        $response->assertSee((string)$messageToday->id)
            ->assertSee((string)$messageAgo->id);
    }

    private function createMessage(array $attributes = []): Message
    {
        $message = new Message();
        $message->template = $attributes['template'] ?? 'insufficient_balance';
        $message->content = $attributes['content'] ?? [];
        $message->recipient_id = $attributes['recipient_id'] ?? 1;
        $message->recipient_type = $attributes['recipient_type'] ?? 'admin';
        $message->warehouse_id = $attributes['warehouse_id'] ?? 1;
        $message->namespace = $attributes['namespace'] ?? 'main';
        $message->status = $attributes['status'] ?? Message::STATUS_UNREAD;
        $message->order_no = $attributes['order_no'] ?? null;
        $message->tracking_no = $attributes['tracking_no'] ?? null;
        $message->SKU = $attributes['SKU'] ?? null;
        $message->barcode = $attributes['barcode'] ?? null;
        $message->original_barcode = $attributes['original_barcode'] ?? null;

        if (array_key_exists('created_at', $attributes)) {
            $message->created_at = $attributes['created_at'];
            $message->updated_at = $attributes['updated_at'] ?? $attributes['created_at'];
        }

        $message->save();

        return $message;
    }

    private function getAdminRecipientId(): int
    {
        $adminUser = AdminUser::find(1);
        return $adminUser ? $adminUser->id : 1;
    }
}
