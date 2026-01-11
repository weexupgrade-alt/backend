<?php

namespace Tests\Feature\Http\Controllers\Admin;

use App\Jobs\Temu\OrderShippingInfoPush;
use App\Models\Temu\TemuQueryBatchOrderList;
use App\OrderAddress;
use App\OutboundOrder;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Queue;
use Tests\old\FeatureTestCase;

/**
 * original_file = /www/zipto/app/Http/Controllers/Admin/ShippingOrdersController.php
 */
// @codingStandardsIgnoreStart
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
                    'label' => 'label-of-pdfs/ignore-label-test.png',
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
            factory(OrderAddress::class)->create([
                'orderable_id' => $outboundOrder->id,
            ]);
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
        $response = $this->adminSignIn()->json('PATCH', 'admin/shipping-orders/' . $outboundOrder->id, [
            'orderType' => 'outbound',
            'updateType' => 'price',
        ]);
        $response->assertStatus(422);
        $response->assertExactJson([
            'message' => '未找到订单记录',
            'code' => 0,
        ]);

        // 订单不存在
        $response = $this->adminSignIn()->json('PATCH', 'admin/shipping-orders/2932', [
            'orderType' => 'outbound',
            'updateType' => 'price',
        ]);
        $response->assertStatus(422);
        $response->assertExactJson([
            'message' => '未找到订单记录',
            'code' => 0,
        ]);
    }
    /**
     * 测试更新TEMU订单tracking成功
     * @group Temu
     */
    public function testUpdateTemuOrderManuallySuccess()
    {
        Queue::fake();
        $updateBody = array(
            'tracking_number' => 'CA23040301',
            'label' => null,
            'orderType' => 'outbound',
            'updateType' => 'tracking',
        );

        $outboundOrder = factory(OutboundOrder::class)->create();
        $batchOrderList = factory(TemuQueryBatchOrderList::class)->create(['user_id' => $outboundOrder->user_id]);
        $batchOrderList->outbound_order_id = $outboundOrder->id;
        $batchOrderList->save();
        factory(OrderAddress::class)->create([
            'orderable_id' => $outboundOrder->id,
        ]);

        $this->adminSignIn()->json('PATCH', 'admin/shipping-orders/' . $outboundOrder->id, $updateBody)
            ->assertStatus(200);

        Queue::assertPushedOn('temu:order-shipping-info-push', OrderShippingInfoPush::class);
    }
    /**
     * 测试更新TEMU订单tracking失败
     * @group Temu
     */
    public function testUpdateTemuOrderManuallyFail()
    {
        $updateBody = array(
            'tracking_number' => 'CA23040301',
            'label' => null,
            'orderType' => 'outbound',
            'updateType' => 'tracking',
        );

        $outboundOrder = factory(OutboundOrder::class)->create();
        $batchOrderList = factory(TemuQueryBatchOrderList::class)->create(['user_id' => $outboundOrder->user_id]);
        $batchOrderList->outbound_order_id = $outboundOrder->id;
        $batchOrderList->state = TemuQueryBatchOrderList::STATE_SHIPPED;
        $batchOrderList->save();
        factory(OrderAddress::class)->create([
            'orderable_id' => $outboundOrder->id,
        ]);

        $this->adminSignIn()->json('PATCH', 'admin/shipping-orders/' . $outboundOrder->id, $updateBody)
            ->assertStatus(422) //此订单已经提交给TEMU，无法修改订单信息
            ->assertSee('\u6b64\u8ba2\u5355\u5df2\u7ecf\u63d0\u4ea4\u7ed9TEMU\uff0c\u65e0\u6cd5\u4fee\u6539\u8ba2\u5355\u4fe1\u606f');
    }
}
// @codingStandardsIgnoreEnd
