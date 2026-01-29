<?php

namespace Tests\Feature\Http\Controllers\Home;

use App\ReturnOrder;
use App\User;
use Tests\FeatureTestCase;

/**
 * original_file = /www/zipto/app/Http/Controllers/Home/ShippingOrdersController.php
 */
// @codingStandardsIgnoreStart
class ShippingOrdersControllerTest extends FeatureTestCase
{
    public function setUp(): void
    {
        parent::setUp();
        $this->mockUserPanel([]);
        $userInfo = User::where(['id' => 80000])->first();
        $this->signIn($userInfo);
    }

    /**
     * @return void
     */
    public function testUpdateOrderManuallySuccess()
    {
        $returnOrder = factory(ReturnOrder::class)->create([
            'user_id' => 80000,
        ]);

        $response = $this->json('PATCH', route('home.shipping-orders.update-order-manually', $returnOrder->id), [
            'tracking_number' => '396273763992',
            'label' => 'label-of-pdfs/ignore-label-test.png',
            'orderType' => 'return-order',
            'updateType' => 'tracking',
        ]);
        $response->assertStatus(200);

        $returnOrder->refresh();
        $this->assertEquals('396273763992', $returnOrder->tracking_no);
        $this->assertEquals('label-of-pdfs/ignore-label-test.png', $returnOrder->getRawOriginal('label_image_url'));
    }
}
// @codingStandardsIgnoreEnd
