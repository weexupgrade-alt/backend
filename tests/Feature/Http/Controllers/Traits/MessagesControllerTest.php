<?php

namespace Tests\Feature\Http\Controllers\Traits;

use App\AdminUser;
use App\Message;
use Tests\FeatureTestCase;
use Tests\Traits\SignIn;

class MessagesControllerTest extends FeatureTestCase
{
    use SignIn;

    /**
     * 用户端默认只能看到近三个月的数据
     */
    public function testIndexWhenNoFilterLimited3Months()
    {
        $this->signIn($this->user);

        $messageToday = $this->createMessage([
            'recipient_id' => $this->user->id,
        ]);

        $messageAgo = $this->createMessage([
            'recipient_id' => $this->user->id,
            'created_at' => now()->subMonths(4),
        ]);

        $response = $this->getJson(route('home.messages.index'));

        $response->assertSee((string)$messageToday->id)
            ->assertDontSee((string)$messageAgo->id);
    }

    /**
     * 用户端 SKU/条码筛选不再只看三个月
     */
    public function testIndexWhenSkuFilterNotLimited3Months()
    {
        $this->signIn($this->user);

        $sku = 'HOME-MSG-SKU-001';
        $messageToday = $this->createMessage([
            'recipient_id' => $this->user->id,
            'SKU' => $sku,
        ]);

        $messageAgo = $this->createMessage([
            'recipient_id' => $this->user->id,
            'SKU' => $sku,
            'created_at' => now()->subMonths(4),
        ]);

        $response = $this->getJson(route('home.messages.index', [
            'multiSkuOrBarCode' => $sku,
        ]));

        $response->assertSee((string)$messageToday->id)
            ->assertSee((string)$messageAgo->id);
    }

    /**
     * 管理端默认只能看到近三个月的数据
     */
    public function testIndexWhenNoFilterLimited3MonthsForAdmin()
    {
        $recipientId = $this->getAdminRecipientId();

        $messageToday = $this->createMessage([
            'recipient_id' => $recipientId,
            'recipient_type' => 'admin',
        ]);

        $messageAgo = $this->createMessage([
            'recipient_id' => $recipientId,
            'recipient_type' => 'admin',
            'created_at' => now()->subMonths(4),
        ]);

        $response = $this->adminSignIn()->get(route('admin.messages.index'));

        $response->assertSee((string)$messageToday->id)
            ->assertDontSee((string)$messageAgo->id);
    }

    /**
     * 管理端 SKU/条码筛选不再只看三个月
     */
    public function testIndexWhenSkuFilterNotLimited3MonthsForAdmin()
    {
        $recipientId = $this->getAdminRecipientId();
        $sku = 'ADMIN-MSG-SKU-001';

        $messageToday = $this->createMessage([
            'recipient_id' => $recipientId,
            'recipient_type' => 'admin',
            'SKU' => $sku,
        ]);

        $messageAgo = $this->createMessage([
            'recipient_id' => $recipientId,
            'recipient_type' => 'admin',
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
        $message->recipient_id = $attributes['recipient_id'] ?? $this->user->id;
        $message->recipient_type = $attributes['recipient_type'] ?? 'user';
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
