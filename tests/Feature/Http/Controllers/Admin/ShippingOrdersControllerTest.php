<?php

namespace Tests\Feature\Http\Controllers\Admin;

use App\OutboundOrder;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\FeatureTestCase;

/**
 * original_file = /www/zipto/app/Http/Controllers/Admin/ShippingOrdersController.php
 */
class ShippingOrdersControllerTest extends FeatureTestCase
{
    use DatabaseTransactions;


    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
    }

    /**
     * @return void
     */
    public function testUpdateOrderManually()
    {
        $bodyList = array(
            0 =>
                array(
                    'tracking_number' => 'CA23040301',
                    'label' => null,
                    'orderType' => 'outbound',
                    'updateType' => 'tracking',
                ),
            1 =>
                array(
                    '运费' => null,
                    '燃油费' => null,
                    '处理费' => null,
                    '服务费' => null,
                    '包材费' => '10',
                    'orderType' => 'outbound',
                    'updateType' => 'price',
                ),
        );
        foreach ($bodyList as $body) {
            $outboundOrder = factory(OutboundOrder::class)->create();
            /**
             * url = /admin/shipping-orders/483557541582868480
             * method = PATCH
             * body = [{"tracking_number":"CA23040301","label":null,"orderType":"outbound","updateType":"tracking"},{"\u8fd0\u8d39":null,"\u71c3\u6cb9\u8d39":null,"\u5904\u7406\u8d39":null,"\u670d\u52a1\u8d39":null,"\u5305\u6750\u8d39":"10","orderType":"outbound","updateType":"price"}]
             */
            $response = $this->adminSignIn()->json('PATCH', 'admin/shipping-orders/' . $outboundOrder->id, $body);
            $response->assertStatus(200);
        }

        // 订单已作废
        $outboundOrder = factory(OutboundOrder::class)->create();
        $outboundOrder->delete();
        $response = $this->adminSignIn()->json('PATCH', 'admin/shipping-orders/' . $outboundOrder->id);
        $response->assertStatus(422);
        $response->assertExactJson([
            'message' => '订单不存在或已作废',
            'code' => 0,
        ]);

        // 订单不存在
        $response = $this->adminSignIn()->json('PATCH', 'admin/shipping-orders/234092893274923840932');
        $response->assertStatus(422);
        $response->assertExactJson([
            'message' => '订单不存在或已作废',
            'code' => 0,
        ]);
    }
}
