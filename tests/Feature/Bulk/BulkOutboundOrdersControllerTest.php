<?php

namespace Tests\Feature\Bulk;

use App\BulkOutboundOrder;
use App\BulkOutboundOrderDelivery;
use App\BulkOutboundOrderDeliveryBox;
use App\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;
use Mockery\MockInterface;
use Tests\FeatureTestCase;
use Tests\Traits\SignIn;

class BulkOutboundOrdersControllerTest extends FeatureTestCase
{
    use SignIn;
    use WithFaker;

    private $user = null;

    public function setUp(): void
    {
        parent::setUp();
        $user = factory(User::class)->make(['balance' => 100, 'credit' => 100, 'confirmed_clause' => true, 'email_verify' => 1]);
        $this->mockUserPanel($user->getAttributes());
        $user->save();
        $this->user = $user;
    }

    /**
     * 三方上传，client 应该能看到 label_image_url 字段
     */
    public function testShowLabelImageUrlWhenCustomerLaber()
    {
        $this->withoutExceptionHandling();
        $bulkOutboundOrder = factory(BulkOutboundOrder::class)->create([
            'order_type' => BulkOutboundOrder::TYPE_CUSTOMER_LABEL,
            'user_id' => $this->user->id
        ]);
        $bulkOutboundOrderDelivery = factory(BulkOutboundOrderDelivery::class)->create([
            'order_id' => $bulkOutboundOrder->id
        ]);

        $labelUrl = '/some-label-image-url';
        factory(BulkOutboundOrderDeliveryBox::class)->create([
            'delivery_id' => $bulkOutboundOrderDelivery->id,
            'label_image_url' => $labelUrl,
            'meta' => ['ups_label' => true]
        ]);

        $this->signIn($this->user)
            ->get(route('home.outbound-orders.get-box-page-data', ['id' => $bulkOutboundOrder->id]))
            ->assertStatus(200)->assertSee($labelUrl);
    }

    /**
     * 非三方上传，client 应该【不能】看到 label_image_url 字段
     */
    public function testShowLabelImageUrlWhenNotCustomerLaber()
    {
        $this->withoutExceptionHandling();
        $bulkOutboundOrder = factory(BulkOutboundOrder::class)->create([
            'order_type' => BulkOutboundOrder::TYPE_BILL_TO_THIRD,
            'user_id' => $this->user->id
        ]);
        $bulkOutboundOrderDelivery = factory(BulkOutboundOrderDelivery::class)->create([
            'order_id' => $bulkOutboundOrder->id
        ]);
        $labelUrl = '/some-label-image-url';
        factory(BulkOutboundOrderDeliveryBox::class)->create([
            'delivery_id' => $bulkOutboundOrderDelivery->id,
            'label_image_url' => $labelUrl,
            'meta' => ['ups_label' => true]
        ]);
        $testResponse = $this->signIn($this->user)
            ->get(route('home.outbound-orders.get-box-page-data', ['id' => $bulkOutboundOrder->id]));
        $testResponse
            ->assertStatus(200)->assertDontSee($labelUrl);
    }
}
