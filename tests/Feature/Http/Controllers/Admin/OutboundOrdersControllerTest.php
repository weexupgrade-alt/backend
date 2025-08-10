<?php

namespace Tests\Feature\Http\Controllers\Admin;

use App\Commodity;
use App\OrderAddress;
use App\OrderItem;
use App\OutboundOrder;
use App\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\FeatureTestCase;

/**
 * original_file = /www/zipto/app/Http/Controllers/Admin/OutboundOrdersController.php
 */
// @codingStandardsIgnoreStart
class OutboundOrdersControllerTest extends FeatureTestCase
{
    use DatabaseTransactions;


    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
        $this->mockMessageServer();
        $user = User::query()->first();
        $this->user = $user;
    }

    /**
     * @return void
     */
    public function testSearch()
    {
        $outboundOrder = factory(OutboundOrder::class)->create([
            'warehouse_id' => $this->user->default_warehouse
        ]);
        $outboundOrder->state = OutboundOrder::STATE_SORTED;
        $outboundOrder->save();
        $bodyList = array(
            0 =>
                array(
                    'query1' => $outboundOrder->orderId,
                    'query2' => $outboundOrder->orderId,
                    'query3' => $outboundOrder->orderId,
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /admin/outbound-orders/search
             * method = GET
             * body = [{"query1":"9632080400654902070400396443702880","query2":"396443702880"}]
             */
            $response = $this->adminSignIn()->json('GET', 'admin/outbound-orders/search', $body);
            $response->assertStatus(200);
        }
    }

    /**
     * @return void
     */
    public function testChangeShippingChannel()
    {
        $outboundOrder = factory(OutboundOrder::class)->create([
            'warehouse_id' => 1,
            'order_type' => OutboundOrder::TYPE_OUTBOUND_ORDER,
        ]);
        $bodyList = array(
            0 =>
                array(
                    'commit' => 'commit',
                    'orderId' => $outboundOrder->orderId,
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /admin/outbound-orders/change-shipping-channel
             * method = GET
             * body = [{"commit":"commit","orderId":"9374810912401901906747"}]
             */
            $response = $this->adminSignIn()->json('GET', 'admin/outbound-orders/change-shipping-channel', $body);
            $response->assertStatus(200);
        }

        // 断言大宗订单不支持变更渠道
        $outboundOrder = factory(OutboundOrder::class)->create([
            'order_type' => OutboundOrder::TYPE_BILL_TO_THIRD,
            'warehouse_id' => 1,
        ]);
        $response = $this->adminSignIn()->json('GET', 'admin/outbound-orders/change-shipping-channel', [
            'commit' => 'commit',
            'orderId' => $outboundOrder->orderId,
        ]);
        $response->assertStatus(400);
        $this->assertEquals('该类型的订单不支持变更渠道：bill_to_third', $response->json('message'));

        // 订单所属仓库与登录用户仓库不一致
        $outboundOrder->warehouse_id = $outboundOrder->warehouse_id + 1;
        $outboundOrder->save();

        $response = $this->adminSignIn()->json('GET', 'admin/outbound-orders/change-shipping-channel', [
            'commit' => 'commit',
            'orderId' => $outboundOrder->orderId,
        ]);

        $response->assertStatus(422)
            ->assertExactJson([
                'message' => '订单所属仓库与当前登录管理员的仓库不一致，禁止操作',
                'code' => 422,
            ]);

        // 语言切换成英文
        app()->setLocale('en_US');
        $response = $this->adminSignIn()->json('GET', 'admin/outbound-orders/change-shipping-channel', [
            'commit' => 'commit',
            'orderId' => $outboundOrder->orderId,
        ]);

        // dd($response->json());
        $response->assertStatus(422)
            ->assertExactJson([
                'message' => 'Order warehouse does not match current admin warehouse, operation prohibited.',
                'code' => 422,
            ]);
    }

    /**
     * @return void
     */
    public function testChangeOrderShippingChannel()
    {
        $outboundOrder = factory(OutboundOrder::class)->create();
        $bodyList = array(
            0 =>
                array(
                    'newChannelKey' => 'DHL_EC_EXP',
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /admin/outbound-orders/483115014249648128/change-shipping-channel
             * method = PATCH
             * body = [{"newChannelKey":"DHL_EC_EXP"}]
             */
            $response = $this->adminSignIn()->json('PATCH', 'admin/outbound-orders/' . $outboundOrder->id . '/change-shipping-channel', $body);
            $response->assertStatus(200);
        }

        // 断言大宗订单不支持变更渠道
        $outboundOrder = factory(OutboundOrder::class)->create([
            'order_type' => OutboundOrder::TYPE_BILL_TO_THIRD,
        ]);
        $response = $this->adminSignIn()->json('PATCH', 'admin/outbound-orders/' . $outboundOrder->id . '/change-shipping-channel', [
            'newChannelKey' => 'DHL_EC_EXP',
        ]);
        $response->assertStatus(400);
        $this->assertEquals('该类型的订单不支持变更渠道bill_to_third', $response->json('message'));
    }

    /**
     * @return void
     */
    public function testIndex()
    {
        $order = \factory(OutboundOrder::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
        ]);
        $order->delete();

        $bodyList = array(
            0 =>
                array(
                    'g' => '1680310939554',
                    'perPage' => '50',
                    'page' => '1',
                ),
            1 =>
                array(
                    'g' => '1680310939554',
                    'perPage' => '50',
                    'page' => '1',
                    'queryMultiOrderId' => '1Z585F520320821475',
                ),
            2 =>
                array(
                    'g' => '1680310939554',
                    'perPage' => '50',
                    'page' => '1',
                    'queryMultiOrderId' => '1Z585F520320821475',
                    'warehouseId' => '2',
                ),
            3 =>
                array(
                    'g' => '1680484768921',
                    'perPage' => '50',
                    'page' => '1',
                    'queryUserId' => '81672',
                    'warehouseId' => null,
                    'queryState' => 'sorted',
                ),
            4 =>
                array(
                    'g' => '1680485236176',
                    'perPage' => '50',
                    'page' => '1',
                    'queryMultiOrderId' => null,
                    'warehouseId' => '2',
                    'queryUserId' => '81595',
                    'queryState' => 'sorted',
                ),
            5 =>
                array(
                    'g' => '1680573104255',
                    'perPage' => '50',
                    'page' => '1',
                    'queryMultiOrderId' => null,
                    'warehouseId' => null,
                    'queryDateRange' => '2023-02-23 - 2023-04-04',
                    'queryUserId' => '82294',
                    'queryState' => 'finished',
                ),
            6 =>
                array(
                    'g' => '1681700389635',
                    'perPage' => '20',
                    'page' => '1',
                    'queryMultiOrderId' => 'O818522304130008',
                    'warehouseId' => '11',
                    'SKU' => '51510C-C-1',
                    'queryState' => 'sorted',
                    'search-multiEquals-orderId' => null,
                    'search-equals-type' => null,
                ),
            7 =>
                array(
                    'queryState' => 'deleted',
                    'exportExcel' => 1,
                    'queryUserId' => 80000,
                    'warehouseId' => 1,
                    'orderType' => $order->orderType,
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /admin/outbound-orders
             * method = GET
             * body = [{"g":"1680310939554","perPage":"50","page":"1"},{"g":"1680310939554","perPage":"50","page":"1","queryMultiOrderId":"1Z585F520320821475"},{"g":"1680310939554","perPage":"50","page":"1","queryMultiOrderId":"1Z585F520320821475","warehouseId":"2"},{"g":"1680484768921","perPage":"50","page":"1","queryUserId":"81672","warehouseId":null,"queryState":"sorted"},{"g":"1680485236176","perPage":"50","page":"1","queryMultiOrderId":null,"warehouseId":"2","queryUserId":"81595","queryState":"sorted"},{"g":"1680573104255","perPage":"50","page":"1","queryMultiOrderId":null,"warehouseId":null,"queryDateRange":"2023-02-23 - 2023-04-04","queryUserId":"82294","queryState":"finished"},{"g":"1681700389635","perPage":"20","page":"1","queryMultiOrderId":"O818522304130008","warehouseId":"11","SKU":"51510C-C-1","queryState":"sorted","search-multiEquals-orderId":null,"search-equals-type":null}]
             */
            $response = $this->adminSignIn()->json('GET', 'admin/outbound-orders', $body);
            $response->assertStatus(200);
        }
    }

    /**
     * @return void
     */
    public function testShow()
    {
        $address = factory(OrderAddress::class)->make();
        $outboundOrder = factory(OutboundOrder::class)->create();
        $outboundOrder->shipTo()->save($address);
        $bodyList = array(
            0 =>
                array(),
            1 =>
                array(
                    'json' => 'true',
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /admin/outbound-orders/478436040080756736
             * method = GET
             * body = [[],{"json":"true"}]
             */
            $response = $this->adminSignIn()->json('GET', 'admin/outbound-orders/' . $outboundOrder->id, $body);
            $response->assertStatus(200);
        }
    }

    public function testDestroy()
    {
        $outboundOrder = factory(OutboundOrder::class)->create();
        $bodyList = array(
            0 =>
                array(),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /admin/outbound-orders/478750619302236160
             * method = DELETE
             * body = [[]]
             */
            $response = $this->adminSignIn()->json('DELETE', 'admin/outbound-orders/' . $outboundOrder->id, $body);
            $response->assertStatus(200);
        }
    }

    /**
     * 测试是否多单筛选
     */
    public function testMultiOrder()
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        $order = factory(OutboundOrder::class)->create([
            'user_id' => $this->user->id,
            'state' => 'draft',
            'shipping_channel_key' => 'ZIPTO_EXP',
            'warehouse_id' => 1,
            'label_image_url' => '',
        ]);
        factory(OrderItem::class)->create([
            'orderable_id' => $order['id'],
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodity['id'],
            'count' => 2,
        ]);

        // whj-notice: 正常更新了 item_count 后再打开
        //        $this->adminSignIn()->json('GET', '/admin/outbound-orders', [
        //            'queryIsMultiOrder' => 'true'
        //        ])->assertOk()->assertSee($order->id);
        //        $this->adminSignIn()->json('GET', '/admin/outbound-orders', [
        //            'queryIsMultiOrder' => 'false'
        //        ])->assertOk()->assertDontSee($order->id);
    }
}
// @codingStandardsIgnoreEnd
