<?php

namespace Tests\Feature\Http\Controllers\Home;

use App\BackendTask;
use App\Commodity;
use App\Jobs\Inventory\AvaiInventoryIncreaseJob;
use App\Models\Temu\TemuQueryBatchOrderList;
use App\Models\Tiktok\TkOrderOutboundOrderMap;
use App\Models\Tiktok\TkOriginalOrder;
use App\Models\WarehouseShippingChannel;
use App\OrderAddress;
use App\OrderItem;
use App\OutboundOrder;
use App\OutboundOrderDeliveryBox;
use App\OutboundOrderDeliveryBoxItem;
use App\User;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\Queue;
use Tests\FeatureTestCase;
use Tests\old\Unit\Services\GeneralParameterValidationParamsTest;


/**
 * original_file = /www/zipto/app/Http/Controllers/Home/OutboundOrdersController.php
 */
// @codingStandardsIgnoreStart
class OutboundOrdersControllerTest extends FeatureTestCase
{
    use WithFaker;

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
    public function testBatchRevert()
    {
        $outboundOrder = factory(OutboundOrder::class)->create();
        $bodyList = array(
            0 =>
                array(
                    'ids' =>
                        array(
                            0 => $outboundOrder->id,
                        ),
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /home/outbound-orders/batch-revert
             * method = PATCH
             * body = [{"ids":["481753874177331200","481753858536771584","481753857572081664"]}]
             */
            $response = $this->json('PATCH', 'home/outbound-orders/batch-revert', $body);
            $response->assertStatus(200);
        }
    }

    /**
     * @return void
     * @todo 文件上传，暂时无法单元测试
     */
    public function testBatchStore()
    {
        $bodyList = array(
            0 =>
                array(
                    'language' => 'zh_CN',
                    'file' =>
                        array(),
                ),
        );
        foreach ($bodyList as $body) {
            $response = $this->json('POST', 'home/outbound-orders/batch-create', $body);
            $response->assertStatus(422);
        }
    }

    /**
     * @return void
     * @group outbound-validation22
     */
    public function testSpreadBatchConfirm()
    {
        $getSpecificFunc = function () {
            $address = factory(OrderAddress::class)->make();
            $outboundOrder = factory(OutboundOrder::class)->create(['user_id' => 80000, 'warehouse_id' => 1, 'shipping_channel_key' => 'PAC_SS','label_image_url' => 'http://baidu.com']);
            $outboundOrder->state = OutboundOrder::STATE_DRAFT;
            $outboundOrder->save();
            $outboundOrder->shipTo()->save($address);
            return $outboundOrder;
        };
        $outboundOrder = $getSpecificFunc();
        $outboundOrderTwo = $getSpecificFunc();
        $specificIds = $outboundOrder->id . ',' . $outboundOrderTwo->id;
        $callbackFuncs = [
            function () {
            },
        ];
        $callbackFuncs[] = function () {
            $address = factory(OrderAddress::class)->make();
            $outboundOrder = factory(OutboundOrder::class)->create([
                'user_id' => 80000,
                'warehouse_id' => 1,
                'state' => 'draft',
                'created_at' => '2023-04-02 18:00:00',
                'shipping_channel_key' => 'PAC_SS',
                'label_image_url' => 'http://baidu.com'
            ]);
            $outboundOrder->shipTo()->save($address);
        };
        $callbackFuncs[] = function () {
            $address = factory(OrderAddress::class)->make();
            $outboundOrder = factory(OutboundOrder::class)->create([
                'user_id' => 80000,
                'warehouse_id' => 1,
                'state' => 'draft',
                'shipping_channel_key' => 'PAC_SS',
                'label_image_url' => 'http://baidu.com'
            ]);
            $outboundOrder->shipTo()->save($address);
        };
        $callbackFuncs[] = function () {
            $address = factory(OrderAddress::class)->make();
            $outboundOrder = factory(OutboundOrder::class)->create([
                'user_id' => 80000,
                'warehouse_id' => 1,
                'state' => 'draft',
                'created_at' => '2023-04-17 18:00:00',
                'shop_name' => '杨如鹏',
                'shipping_channel_key' => 'PAC_SS',
                'label_image_url' => 'http://baidu.com'
            ]);
            $outboundOrder->shipTo()->save($address);
        };
        $bodyList = array(
            0 =>
                array(
                    'specificIds' => $specificIds,
                ),
            1 =>
                array(
                    'preCheck' => false,
                    'currentState' => 'draft',
                    'queryDateRange' => '2023-04-02 - 2023-04-02',
                ),
            2 =>
                array(
                    'preCheck' => false,
                    'currentState' => 'draft',
                ),
            3 =>
                array(
                    'preCheck' => false,
                    'currentState' => 'draft',
                    'queryDateRange' => '2023-04-17 - 2023-04-17',
                    'queryShopName' => '杨如鹏',
                ),
        );
        foreach ($bodyList as $k => $body) {
            if (isset($callbackFuncs[$k])) {
                $callbackFuncs[$k]();
            }
            /**
             * url = /home/outbound-orders/spread-batch-confirm
             * method = PATCH
             * body = [{"specificIds":"482714542825148416,482714542082756608,482714541315198976"},{"preCheck":false,"currentState":"draft","queryDateRange":"2023-04-02 - 2023-04-02"},{"preCheck":false,"currentState":"draft"},{"preCheck":false,"currentState":"draft","queryDateRange":"2023-04-17 - 2023-04-17","queryShopName":"\u6768\u5982\u9e4f"}]
             */
            $response = $this->json('PATCH', 'home/outbound-orders/spread-batch-confirm', $body);
            $response->assertStatus(200);
        }
    }

    /**
     * @return void
     */
    public function testSpreadBatchDelete()
    {
        $address = factory(OrderAddress::class)->make();
        $outboundOrder = factory(OutboundOrder::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
            'state' => 'draft',
            'shipping_channel_key' => 'PAC_SS'
        ]);
        $outboundOrder->shipTo()->save($address);
        $bodyList = array(
            0 =>
                array(
                    'preCheck' => false,
                    'currentState' => 'draft',
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /home/outbound-orders/spread-batch-delete
             * method = DELETE
             * body = [{"preCheck":false,"currentState":"draft"}]
             */
            $response = $this->json('DELETE', 'home/outbound-orders/spread-batch-delete', $body);
            $response->assertStatus(200);
        }
    }

    /**
     * @return void
     */
    public function testDuplicate()
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => 80000,
        ]);
        $address = factory(OrderAddress::class)->make();
        $outboundOrder = factory(OutboundOrder::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
            'state' => 'draft',
        ]);
        factory(OrderItem::class)->create([
            'orderable_id' => $outboundOrder['id'],
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodity['id'],
            'count' => 1,
            'lock_status' => OrderItem::SKU_SUFFINCIENCY,
        ]);
        $outboundOrder->shipTo()->save($address);
        $bodyList = array(
            0 =>
                array(),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /home/outbound-orders/476511842416594944/duplicate
             * method = PATCH
             * body = [[]]
             */
            $response = $this->json('PATCH', 'home/outbound-orders/' . $outboundOrder->id . '/duplicate', $body);
            $response->assertStatus(200);
            // 一键重发后，order_item 的 lock_status 字段应该被重置，也就是null
            $this->assertEquals(OrderItem::latest('id')->first()->lock_status, null);
        }
    }

    /**
     * 小包出库复制订单 - 成功
     * @group OutboundOrders
     */
    public function testOutboundOrdersDuplicateSuccess()
    {
        $order = factory(OutboundOrder::class)->create([
            'user_id' => $this->user->id,
            'warehouse_id' => $this->user->default_warehouse,
        ]);
        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id
        ]);
        $this->signIn($order->user)->patchJson(
            route('home.outbound-orders.duplicate', ['id' => $order->id])
        )->assertStatus(200);
    }

    /**
     * 小包出库复制订单 - 失败 - 仓库不匹配
     * @group OutboundOrders
     */
    public function testOutboundOrdersDuplicateFailWithDiffrentWarehouse()
    {
        $order = factory(OutboundOrder::class)->create([
            'user_id' => $this->user->id,
        ]);
        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id
        ]);
        // dd($order->warehouse_id, $order->user->default_warehouse);
        $this->signIn($order->user)->patchJson(
            route('home.outbound-orders.duplicate', ['id' => $order->id])
        )->assertExactJson([
            'message' => '原订单仓库与当前默认仓库不一致，不支持重发',
            'code' => 422,
        ]);
    }

    /**
     * 非转运批量中转订单一键重发 - 成功
     * @group OutboundOrders
     */
    public function testTransferOrdersDuplicateSuccess()
    {
        $this->withoutExceptionHandling();
        $order = factory(OutboundOrder::class)->create([
            'user_id' => $this->user->id,
            'warehouse_id' => 1,
            'is_transport' => false,
            'order_type' => OutboundOrder::TYPE_TRANSFER,
            'shipping_channel_key' => 'UPS_GRD',
        ]);

        $box = factory(OutboundOrderDeliveryBox::class)->create([
             'order_id' => $order->id,
        ]);
        $bulkCommodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        factory(OutboundOrderDeliveryBoxItem::class)->create([
            'box_id' => $box->id,
            'commodity_id' => $bulkCommodity->id,
            'count' => 1,
        ]);
        $order->items()->create([
            'commodity_id' => $bulkCommodity->id,
            'count' => 1,
        ]);
        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id,
            'orderable_type' => OutboundOrder::class,
        ]);

        $this->signIn($order->user)->patchJson(
            route('home.outbound-orders.duplicate', ['id' => $order->id])
        )->assertStatus(200);
    }

    /**
     * 平台自提直连订单一键重发 - 成功
     * @group OutboundOrders
     */
    public function testBillToThirdOrdersDuplicateSuccess()
    {
        $order = factory(OutboundOrder::class)->create([
            'user_id' => $this->user->id,
            'warehouse_id' => 1,
            'is_transport' => false,
            'order_type' => OutboundOrder::TYPE_BILL_TO_THIRD,
            'shipping_channel_key' => 'UPS_GRD',
        ]);

        $bulkCommodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        $order->items()->create([
            'commodity_id' => $bulkCommodity->id,
            'count' => 1,
        ]);
        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id,
            'orderable_type' => OutboundOrder::class,
        ]);
        $this->signIn($order->user)->patchJson(
            route('home.outbound-orders.duplicate', ['id' => $order->id])
        )->assertStatus(200);
    }

    /**
     * 转运批量中转订单一键重发 - 失败（不支持）
     * @group OutboundOrders
     */
    public function testTransportTransferOrdersDulicateFailed()
    {
        $order = factory(OutboundOrder::class)->create([
            'user_id' => $this->user->id,
            'warehouse_id' => 1,
            'is_transport' => true,
            'order_type' => OutboundOrder::TYPE_TRANSFER,
            'shipping_channel_key' => 'UPS_GRD',
        ]);

        $box = factory(OutboundOrderDeliveryBox::class)->create([
            'order_id' => $order->id,
        ]);
        $bulkCommodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        factory(OutboundOrderDeliveryBoxItem::class)->create([
            'box_id' => $box->id,
            'commodity_id' => $bulkCommodity->id,
            'count' => 1,
        ]);
        $order->items()->create([
            'commodity_id' => $bulkCommodity->id,
            'count' => 1,
        ]);
        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id,
            'orderable_type' => OutboundOrder::class,
        ]);
        $this->signIn($order->user)->patchJson(
            route('home.outbound-orders.duplicate', ['id' => $order->id])
        )->assertStatus(422)->assertSee('\u8be5\u8ba2\u5355\u7c7b\u578b\u4e0d\u652f\u6301\u4e00\u952e\u91cd\u53d1transfer');
    }

    /**
     * @return void
     */
    public function testConfirm()
    {
        $address = factory(OrderAddress::class)->make();
        $outboundOrder = factory(OutboundOrder::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
            'state' => 'draft',
            'shipping_channel_key' => 'PAC_SS',
            'label_image_url' => 'http://baidu.com'
        ]);
        $outboundOrder->shipTo()->save($address);
        $bodyList = array(
            0 =>
                array(
                    'event' => 'confirm',
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /home/outbound-orders/482710101677969408/confirm
             * method = PATCH
             * body = [[]]
             */
            $response = $this->json('PATCH', 'home/outbound-orders/' . $outboundOrder->id . '/change-state', $body);
            $response->assertStatus(200);
        }
    }

    /**
     * @return void
     */
    public function testCancelConfirm()
    {
        Queue::fake();
        $address = factory(OrderAddress::class)->make();
        $outboundOrder = factory(OutboundOrder::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
            'shipping_channel_key' => 'PAC_SS',
        ]);
        $commodity = factory(Commodity::class)->create([
            'user_id' => 80000,
        ]);
        factory(OrderItem::class)->create([
            'orderable_id' => $outboundOrder['id'],
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodity['id'],
            'count' => 1,
        ]);
        $outboundOrder->state = OutboundOrder::STATE_WAITING_FOR_SORT;
        $outboundOrder->stock_sufficiency = true;
        $outboundOrder->save();
        $outboundOrder->shipTo()->save($address);
        $bodyList = array(
            0 =>
                array(
                    'event' => 'cancel_confirm',
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /home/outbound-orders/482540813256101888/cancel-confirm
             * method = PATCH
             * body = [[]]
             */
            $response = $this->json('PATCH', 'home/outbound-orders/' . $outboundOrder->id . '/change-state', $body);
            $response->assertStatus(200);
        }

        // 断言取消任务5秒后，触发 AvaiInventoryIncreaseJob
        Queue::assertPushed(function (AvaiInventoryIncreaseJob $job) {
            return $job->delay < now()->addSeconds(5) && $job->delay > now()->addSeconds(4);
        });
    }

    /**
     * @return void
     * @group ExcelExport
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
                    'queryDateRange' => '2023-04-01 - 2023-04-27',
                    'exportExcel' => true,
                    'language' => 'zh_CN',
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /home/outbound-orders
             * method = HEAD
             * body = [{"queryDateRange":"2023-04-01 - 2023-04-27","exportExcel":"true","token":"eyJ0eXAiOiJKV1QiLCJhbGciOiJIUzI1NiJ9.eyJpc3MiOiJodHRwOi8vMTcyLjMxLjM2LjE5L2xvZ2luIiwiaWF0IjoxNjgyNTU3NjQ1LCJleHAiOjE2ODI2NDQwNDUsIm5iZiI6MTY4MjU1NzY0NSwianRpIjoieUJFVE1iV0N5M3dZa01LVyIsInN1YiI6IjgyMTk5IiwicHJ2IjoiODdlMGFmMWVmOWZkMTU4MTJmZGVjOTcxNTNhMTRlMGIwNDc1NDZhYSIsImVtcGxveWVlX3Rva2VuIjpudWxsfQ.Zgf4t7rloMT8f3s9Q9n48J9N2hIgwz2X-bqcK2GYs8o","language":"zh_CN"}]
             */
            $response = $this->json('GET', 'home/outbound-orders', $body);
            $response->assertStatus(200);
            $responseContent = $response->getContent();
            $responseArray = json_decode($responseContent, true);
            $res = BackendTask::query()->where(['id' => $responseArray['data']['id']])->exists();
            $this->assertTrue($res);
        }
    }

    /**
     * @return void
     * @group ExcelExport
     */
    public function testIndex2()
    {
        $order = \factory(OutboundOrder::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
        ]);
        $order->delete();
        $bodyList = array(
            0 =>
                array(
                    'currentState' => 'deleted',
                    'exportExcel' => 1,
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /home/outbound-orders
             * method = HEAD
             * body = [{"queryDateRange":"2023-04-01 - 2023-04-27","exportExcel":"true","token":"eyJ0eXAiOiJKV1QiLCJhbGciOiJIUzI1NiJ9.eyJpc3MiOiJodHRwOi8vMTcyLjMxLjM2LjE5L2xvZ2luIiwiaWF0IjoxNjgyNTU3NjQ1LCJleHAiOjE2ODI2NDQwNDUsIm5iZiI6MTY4MjU1NzY0NSwianRpIjoieUJFVE1iV0N5M3dZa01LVyIsInN1YiI6IjgyMTk5IiwicHJ2IjoiODdlMGFmMWVmOWZkMTU4MTJmZGVjOTcxNTNhMTRlMGIwNDc1NDZhYSIsImVtcGxveWVlX3Rva2VuIjpudWxsfQ.Zgf4t7rloMT8f3s9Q9n48J9N2hIgwz2X-bqcK2GYs8o","language":"zh_CN"}]
             */
            $response = $this->json('GET', 'home/outbound-orders', $body);
            $response->assertStatus(200);
            $responseContent = $response->getContent();
            $responseArray = json_decode($responseContent, true);
            $res = BackendTask::query()->where(['id' => $responseArray['data']['id']])->exists();
            $this->assertTrue($res);
        }
    }

    /**
     * @return void
     */
    public function testStore()
    {
        $shippingChannels = [
            'FedEx_GRD',
            'UPS_GRD',
            'ZIPTO_EXP',
        ];
        foreach ($shippingChannels as $shippingChannels) {
            factory(WarehouseShippingChannel::class)->create([
                'warehouse_id' => 1,
                'channel_key' => $shippingChannels,
            ]);
        }

        $commodity = factory(Commodity::class)->create([
            'user_id' => 80000,
            'width' => 1,
            'length' => 1,
            'height' => 1,
            'weight' => 1
        ]);

        $bodyList = array(
            0 =>
                array(
                    'consigneeAddress' =>
                        array(
                            'country' => 'US',
                            'contact_name' => 'Melissa Casebolt',
                            'state' => 'MI',
                            'city' => 'Ironwood',
                            'street1' => '413 Kennedy St',
                            'postal_code' => '49938',
                            'phone' => '(989) 501-2744',
                        ),
                    'shipping_channel_key' => 'FedEx_GRD',
                    'ref_no' => '108809168608931',
                    'items' =>
                        array(
                            0 =>
                                array(
                                    'count' => 1,
                                    'key' => $commodity->id,
                                ),
                        ),
                    'orderType' => 'outbound_order',
                ),
            1 =>
                array(
                    'consigneeAddress' =>
                        array(
                            'country' => 'US',
                            'contact_name' => 'Jorge Martínez',
                            'state' => 'FL',
                            'city' => 'KISSIMMEE',
                            'street1' => '623 BEAR CT',
                            'phone' => '+1 619-854-2705 ext. 09754',
                            'postal_code' => '34759-4230',
                        ),
                    'shipping_channel_key' => 'UPS_GRD',
                    'ref_no' => '112-5346558-6648219',
                    'items' =>
                        array(
                            0 =>
                                array(
                                    'count' => 1,
                                    'key' => $commodity->id,
                                ),
                        ),
                    'orderType' => 'outbound_order',
                ),
            2 =>
                array(
                    'consigneeAddress' =>
                        array(
                            'country' => 'US',
                            'contact_name' => 'Chris Gronsky',
                            'street1' => '1942 LUCINA AVE',
                            'city' => 'PITTSBURGH',
                            'state' => 'PA',
                            'postal_code' => '15210-4158',
                        ),
                    'shipping_channel_key' => 'UPS_GRD',
                    'ref_no' => '112-4225299-1468201',
                    'is_sigcon' => false,
                    'items' =>
                        array(
                            0 =>
                                array(
                                    'count' => 1,
                                    'key' => $commodity->id,
                                ),
                        ),
                    'orderType' => 'outbound_order',
                ),
            3 =>
                array(
                    'consigneeAddress' =>
                        array(
                            'country' => 'US',
                            'contact_name' => 'Krystal Strong-Holtz',
                            'street1' => '34558 Donnelly',
                            'city' => 'Westland',
                            'state' => 'MI',
                            'postal_code' => '48185',
                            'phone' => '+1 415-851-9136 ext. 74478',
                        ),
                    'shipping_channel_key' => 'ZIPTO_EXP',
                    'is_sigcon' => false,
                    'ref_no' => 'Crystiles + Krystal Strong-Holtz',
                    'shop_name' => 'Crystiles',
                    'items' =>
                        array(
                            0 =>
                                array(
                                    'count' => 1,
                                    'key' => $commodity->id,
                                ),
                        ),
                    'orderType' => 'outbound_order',
                ),
            4 =>
                array(
                    'consigneeAddress' =>
                        array(
                            'country' => 'US',
                            'contact_name' => 'Craig Fulton',
                            'state' => 'OH',
                            'city' => 'COLUMBUS',
                            'street1' => '2100 EMMYS WAY',
                            'postal_code' => '43228-7505',
                            'phone' => '1 619-854-2705 ext. 42920',
                        ),
                    'shipping_channel_key' => 'UPS_GRD',
                    'items' =>
                        array(
                            0 =>
                                array(
                                    'count' => 1,
                                    'key' => $commodity->id,
                                ),
                        ),
                    'orderType' => 'outbound_order',
                ),
            5 =>
                array(
                    'consigneeAddress' =>
                        array(
                            'country' => 'US',
                            'contact_name' => 'Tasha Scott',
                            'state' => 'OH',
                            'city' => 'Youngstown',
                            'street1' => '438 N Osborn Ave',
                            'postal_code' => '44509-1849',
                            'phone' => '3307702727',
                        ),
                    'shipping_channel_key' => 'ZIPTO_EXP',
                    'is_sigcon' => false,
                    'shop_name' => 'MWE',
                    'ref_no' => 'MWE-EBAY-07-09862-91645',
                    'remark' => 'XM10SWT013477',
                    'items' =>
                        array(
                            0 =>
                                array(
                                    'count' => 1,
                                    'key' => $commodity->id,
                                ),
                        ),
                    'orderType' => 'outbound_order',
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /home/outbound-orders
             * method = POST
             * body = [{"consigneeAddress":{"country":"US","contact_name":"Melissa Casebolt","state":"MI","city":"Ironwood","street1":"413 Kennedy St","postal_code":"49938","phone":"(989) 501-2744"},"shipping_channel_key":"FedEx_GRD","ref_no":"108809168608931","is_package":true,"items":[{"count":1,"key":128802}],"orderType":"outbound_order"},{"consigneeAddress":{"country":"US","contact_name":"Jorge Mart\u00ednez","state":"FL","city":"KISSIMMEE","street1":"623 BEAR CT","phone":"+1 619-854-2705 ext. 09754","postal_code":"34759-4230"},"shipping_channel_key":"UPS_GRD","ref_no":"112-5346558-6648219","items":[{"count":1,"key":"456683938769932288"}],"orderType":"outbound_order"},{"consigneeAddress":{"country":"US","contact_name":"Chris Gronsky","street1":"1942 LUCINA AVE","city":"PITTSBURGH","state":"PA","postal_code":"15210-4158"},"shipping_channel_key":"UPS_GRD","ref_no":"112-4225299-1468201","is_package":false,"is_sigcon":false,"items":[{"count":1,"key":"435701416519143424"}],"orderType":"outbound_order"},{"consigneeAddress":{"country":"US","contact_name":"Krystal Strong-Holtz","street1":"34558 Donnelly","city":"Westland","state":"MI","postal_code":"48185","phone":"+1 415-851-9136 ext. 74478"},"shipping_channel_key":"ZIPTO_EXP_PLUS","is_sigcon":false,"ref_no":"Crystiles + Krystal Strong-Holtz","shop_name":"Crystiles","is_package":true,"items":[{"count":1,"key":113087}],"orderType":"outbound_order"},{"consigneeAddress":{"country":"US","contact_name":"Craig Fulton","state":"OH","city":"COLUMBUS","street1":"2100 EMMYS WAY","postal_code":"43228-7505","phone":"1 619-854-2705 ext. 42920"},"shipping_channel_key":"UPS_GRD","items":[{"count":1,"key":"405541776573730816"}],"orderType":"outbound_order"},{"consigneeAddress":{"country":"US","contact_name":"Tasha Scott","state":"OH","city":"Youngstown","street1":"438 N Osborn Ave","postal_code":"44509-1849","phone":"3307702727"},"shipping_channel_key":"ZIPTO_EXP","is_sigcon":false,"shop_name":"MWE","ref_no":"MWE-EBAY-07-09862-91645","remark":"XM10SWT013477","is_package":true,"items":[{"count":1,"key":"348360386350813184"}],"orderType":"outbound_order"}]
             */
            $response = $this->json('POST', 'home/outbound-orders', $body);
            $response->assertStatus(200);
        }
    }

    /**
     * @return void
     */
    public function testShow()
    {
        $this->mockUserPanel([
            'user_id' => 80000,
            'balance' => 0,
            'credit' => 0,
        ]);
        $address = factory(OrderAddress::class)->make();
        $outboundOrder = factory(OutboundOrder::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
            'shipping_channel_key' => 'PAC_SS',
        ]);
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
             * url = /home/outbound-orders/482362520670179328
             * method = GET
             * body = [[],{"json":"true"}]
             */
            $response = $this->json('GET', 'home/outbound-orders/' . $outboundOrder->id, $body);
            $response->assertStatus(200);
        }
    }

    /**
     * @return void
     */
    public function testUpdate()
    {
        $address = factory(OrderAddress::class)->make();
        $outboundOrder = factory(OutboundOrder::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
        ]);
        factory(WarehouseShippingChannel::class)->create([
            'warehouse_id' => $outboundOrder->warehouse_id,
            'channel_key' => 'ZIPTO_EXP',
        ]);
        $commodity = factory(Commodity::class)->create([
            'user_id' => 80000,
            'width' => 1,
            'length' => 1,
            'height' => 1,
            'weight' => 1
        ]);
        $outboundOrder->shipTo()->save($address);
        $bodyList = array(
            0 =>
                array(
                    'ref_no' => null,
                    'shop_name' => null,
                    'remark' => null,
                    'shipping_channel_key' => 'ZIPTO_EXP',
                    'is_sigcon' => false,
                    'consigneeAddress' =>
                        array(
                            'contact_name' => 'Leslie Cyril ASAP 13923',
                            'country' => 'US',
                            'state' => 'FL',
                            'city' => 'Lauderdale Lakes',
                            'street1' => '3750 W Oakland Park Blvd',
                            'street2' => null,
                            'street3' => null,
                            'postal_code' => '333111152',
                            'phone' => '8768664499',
                        ),
                    'items' =>
                        array(
                            0 =>
                                array(
                                    'count' => 1,
                                    'key' => $commodity->id,
                                ),
                        ),
                    'orderType' => 'outbound_order',
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /home/outbound-orders/482540813256101888
             * method = PATCH
             * body = [{"ref_no":null,"shop_name":null,"remark":null,"is_package":true,"sku_info":null,"shipping_channel_key":"ZIPTO_EXP_PLUS","is_sigcon":false,"consigneeAddress":{"contact_name":"Leslie Cyril ASAP 13923","country":"US","state":"FL","city":"Lauderdale Lakes","street1":"3750 W Oakland Park Blvd","street2":null,"street3":null,"postal_code":"333111152","phone":"8768664499"},"items":[{"count":2,"key":124005},{"count":1,"key":124004}],"orderType":"outbound_order"}]
             */
            $response = $this->json('PATCH', 'home/outbound-orders/' . $outboundOrder->id, $body);
            $response->assertStatus(200);
        }
    }

    /**
     * @return void
     */
    public function testDestroy()
    {
        $address = factory(OrderAddress::class)->make();
        $outboundOrder = factory(OutboundOrder::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
        ]);
        $outboundOrder->shipTo()->save($address);
        $bodyList = array(
            0 =>
                array(),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /home/outbound-orders/481753858536771584
             * method = DELETE
             * body = [[]]
             */
            $response = $this->json('DELETE', 'home/outbound-orders/' . $outboundOrder->id, $body);
            $response->assertStatus(200);
        }
    }
    /**
     * 测试TEMU订单草稿确认失败
     * @group Temu
     * @group outbound-validation
     */
    public function testConfirmTemuOrderBlocked()
    {
        $outboundOrder = factory(OutboundOrder::class)->create([
            'user_id' => 80000,
            'shipping_channel_key' => 'FedEx_GRD'
        ]);
        $batchOrderList = factory(TemuQueryBatchOrderList::class)->create(['user_id' => $outboundOrder->user_id]);
        $batchOrderList->outbound_order_id = $outboundOrder->id;
        $batchOrderList->save();

        $this->json('PATCH', 'home/outbound-orders/' . $outboundOrder->id . '/change-state', ['event' => 'confirm'])
            ->assertStatus(400)
            ->assertSee('该订单已发送至第三方合作平台，无法操作。');
    }
    /**
     * 测试撤回TEMU订单到草稿失败
     * @group Temu
     * @group outbound-validation
     */
    public function testCancelTemuOrderBlocked()
    {
        $outboundOrder = factory(OutboundOrder::class)->create([
            'user_id' => 80000,
            'shipping_channel_key' => 'FedEx_GRD'
        ]);
        $batchOrderList = factory(TemuQueryBatchOrderList::class)->create(['user_id' => $outboundOrder->user_id]);
        $batchOrderList->outbound_order_id = $outboundOrder->id;
        $batchOrderList->save();

        $this->json('PATCH', 'home/outbound-orders/' . $outboundOrder->id . '/change-state', ['event' => 'cancel_confirm'])
            ->assertStatus(400)
            ->assertSee('该订单已发送至第三方合作平台，无法操作。');
    }
    /**
     * 测试作废TEMU订单失败
     * @group Temu
     */
    public function testDeleteTemuOrderBlocked()
    {
        $outboundOrder = factory(OutboundOrder::class)->create([
            'user_id' => 80000,
            'shipping_channel_key' => 'FedEx_GRD'
        ]);
        $batchOrderList = factory(TemuQueryBatchOrderList::class)->create(['user_id' => $outboundOrder->user_id]);
        $batchOrderList->outbound_order_id = $outboundOrder->id;
        $batchOrderList->save();

        $this->json('DELETE', 'home/outbound-orders/' . $outboundOrder->id)
            ->assertStatus(422) // 该订单已发送至第三方合作平台，无法操作。
            ->assertSee('\\u8be5\u8ba2\u5355\u5df2\u53d1\u9001\u81f3\u7b2c\u4e09\u65b9\u5408\u4f5c\u5e73\u53f0\uff0c\u65e0\u6cd5\u64cd\u4f5c\u3002');
    }
    /**
     * 测试批量作废TEMU订单失败
     * @group Temu
     * @group outbound-validation
     */
    public function testBatchDeleteTemuOrderBlocked()
    {
        $shouldDelete = factory(OutboundOrder::class)->create([
            'warehouse_id' => 1,
            'user_id' => 80000,
            'shipping_channel_key' => 'FedEx_GRD'
        ]);
        $outboundOrder = factory(OutboundOrder::class)->create([
            'warehouse_id' => 1,
            'user_id' => 80000,
            'shipping_channel_key' => 'FedEx_GRD'
        ]);
        $batchOrderList = factory(TemuQueryBatchOrderList::class)->create(['user_id' => $outboundOrder->user_id]);
        $batchOrderList->outbound_order_id = $outboundOrder->id;
        $batchOrderList->save();
        $outboundOrder->state = OutboundOrder::STATE_WAITING_FOR_SORT;
        $outboundOrder->save();
        $shouldDelete->state = OutboundOrder::STATE_WAITING_FOR_SORT;
        $shouldDelete->save();

        $this->json(
            'DELETE',
            'home/outbound-orders/spread-batch-delete',
            ['currentState' => OutboundOrder::STATE_WAITING_FOR_SORT,'preCheck' => false]
        )
            ->assertStatus(422) // 该订单已发送至第三方合作平台，无法操作。
            ->assertSee('\u8be5\u8ba2\u5355\u5df2\u53d1\u9001\u81f3\u7b2c\u4e09\u65b9\u5408\u4f5c\u5e73\u53f0\uff0c\u65e0\u6cd5\u64cd\u4f5c\u3002');
    }
    /**
     * 测试撤回 Tiktok 订单到草稿失败
     * @group Tiktok
     * @group outbound-validation
     */
    public function testCancelTiktokOrderBlocked()
    {
        $outboundOrder = factory(OutboundOrder::class)->create([
            'user_id' => 80000,
            'shipping_channel_key' => 'FedEx_GRD'
        ]);
        $tkOrder = factory(TkOriginalOrder::class)->create(['user_id' => 80000]);
        factory(TkOrderOutboundOrderMap::class)->create([
            'user_id' => 80000,
            'tk_original_order_id' => $tkOrder->id,
            'outbound_order_id' => $outboundOrder->id
        ]);

        $this->json('PATCH', 'home/outbound-orders/' . $outboundOrder->id . '/change-state', ['event' => 'cancel_confirm'])
            ->assertStatus(400)
            ->assertSee('该订单已发送至第三方合作平台，无法操作。');
    }
    /**
     * 测试作废 Tiktok 订单失败
     * @group Tiktok
     */
    public function testDeleteTiktokOrderBlocked()
    {
        $outboundOrder = factory(OutboundOrder::class)->create([
            'user_id' => 80000,
            'shipping_channel_key' => 'FedEx_GRD'
        ]);
        $tkOrder = factory(TkOriginalOrder::class)->create(['user_id' => 80000]);
        factory(TkOrderOutboundOrderMap::class)->create([
            'user_id' => 80000,
            'tk_original_order_id' => $tkOrder->id,
            'outbound_order_id' => $outboundOrder->id
        ]);

        $this->json('DELETE', 'home/outbound-orders/' . $outboundOrder->id)
            ->assertStatus(422) // 该订单已发送至第三方合作平台，无法操作。
            ->assertSee('\\u8be5\u8ba2\u5355\u5df2\u53d1\u9001\u81f3\u7b2c\u4e09\u65b9\u5408\u4f5c\u5e73\u53f0\uff0c\u65e0\u6cd5\u64cd\u4f5c\u3002');
    }

    /**
     * @return void
     */
    public function testCancelConfirmFail()
    {
        Queue::fake();
        $address = factory(OrderAddress::class)->make();
        $outboundOrder = factory(OutboundOrder::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
            'shipping_channel_key' => 'USPS_PM',
        ]);
        $commodity = factory(Commodity::class)->create([
            'user_id' => 80000,
        ]);
        factory(OrderItem::class)->create([
            'orderable_id' => $outboundOrder['id'],
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodity['id'],
            'count' => 1,
        ]);
        $outboundOrder->state = OutboundOrder::STATE_WAITING_FOR_SORT;
        $outboundOrder->stock_sufficiency = true;
        $outboundOrder->save();
        $outboundOrder->shipTo()->save($address);

        $response = $this->json('PATCH', 'home/outbound-orders/' . $outboundOrder->id . '/change-state', [
            'event' => 'cancel_confirm',
        ]);

        $response->assertStatus(400);

        $response->assertExactJson([
            'data' => [],
            'meta' => [],
            'message' => '物流渠道USPS_PM无法撤为草稿，请核对',
            'code' => 400,
        ]);
    }

    public function testIndexSuccess()
    {
        $order = factory(OutboundOrder::class)->create([
            'user_id' => $this->user->id,
            'warehouse_id' => 1,
            'shop_name' => 'abc',
        ]);
        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id
        ]);
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        factory(OrderItem::class)->create([
            'orderable_id' => $order['id'],
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodity['id'],
            'count' => 1,
        ]);
        $response = $this->signIn($order->user)->get(
            route('home.outbound-orders.index')
        );
        $response->assertStatus(200);
        $data = $response->json('data.data.0');
        // 应当有 ship_to 和 items.commodity
        $this->assertArrayHasKey('items', $data);
        $this->assertArrayHasKey('commodity', $data['items'][0]);
        $this->assertArrayHasKey('ship_to', $data);
    }


    /**
     * 测试请求校验
     */
    public function testIndexRequest()
    {
        $resposne = $this->signIn($this->user)->get(route('home.outbound-orders.index', [
            'exportExcel' => 'asd'
        ]));
        $resposne->assertStatus(400);
        $content = json_decode($resposne->content(), true);
        $this->assertEquals('选定的 export excel 是无效的', $content['message']); // @codingStandardsIgnoreLine

        $resposne = $this->signIn($this->user)->get(route('home.outbound-orders.index', [
            'queryIsMultiOrder' => 'asd'
        ]));
        $resposne->assertStatus(400);
        $content = json_decode($resposne->content(), true);
        $this->assertEquals('选定的 query is multi order 是无效的', $content['message']); // @codingStandardsIgnoreLine

        $resposne = $this->signIn($this->user)->get(route('home.outbound-orders.index', [
            'isOutOfStock' => 'asd'
        ]));
        $resposne->assertStatus(400);
        $content = json_decode($resposne->content(), true);
        $this->assertEquals('is out of stock 必须是数字', $content['message']); // @codingStandardsIgnoreLine


        $resposne = $this->signIn($this->user)->get(route('home.outbound-orders.index', [
            'isTransport' => 'asd'
        ]));
        $resposne->assertStatus(400);
        $content = json_decode($resposne->content(), true);
        $this->assertEquals('is transport 必须是数字', $content['message']); // @codingStandardsIgnoreLine


        // 验证一下时间范围
        foreach (GeneralParameterValidationParamsTest::validateRangeDateErrorCondition() as $key => $message) {
            $resposne = $this->signIn($this->user)->get(route('home.outbound-orders.index', [
                'queryDateRange' => $key
            ]));
            $resposne->assertStatus(400);
            $content = json_decode($resposne->content(), true);
            $this->assertEquals($message, $content['message']);
        }

        $resposne = $this->signIn($this->user)->get(route('home.outbound-orders.index', [
            'queryDateRange' => GeneralParameterValidationParamsTest::validateRangeDateSuccessCondition()
        ]));
        $resposne->assertOk();
    }


    /**
     * queryShopName 筛选
     */
    public function testIndexWhenFilterShopName()
    {
        $order = factory(OutboundOrder::class)->create([
            'user_id' => $this->user->id,
            'warehouse_id' => 1,
            'shop_name' => 'abc',
        ]);
        //验证queryShopName能正常搜索
        $response = $this->signIn($this->user)->get(
            route('home.outbound-orders.index', ['queryShopName' => $order->shop_name])
        );
        $response->assertSee($order->id)->assertStatus(200);
    }

    /**
     * 是否多单 筛选
     */
    public function testIndexWhenFilterMultiOrder()
    {
        $this->withoutExceptionHandling();
        $singleOrder = factory(OutboundOrder::class)->create([
            'user_id' => $this->user->id,
            'warehouse_id' => 1,
            'item_count' => 1,
        ]);
        factory(OrderAddress::class)->create([
            'orderable_id' => $singleOrder->id,
            'orderable_type' => OutboundOrder::class,
        ]);
        $commodity = factory(Commodity::class)->create(['user_id' => $this->user->id]);
        $singleOrder->items()->create([
            'commodity_id' => $commodity->id,
            'count' => 1,
        ]);
        $multiOrder = factory(OutboundOrder::class)->create([
            'user_id' => $this->user->id,
            'warehouse_id' => 1,
            'item_count' => 2,
        ]);
        factory(OrderAddress::class)->create([
            'orderable_id' => $multiOrder->id,
            'orderable_type' => OutboundOrder::class,
        ]);
        $multiOrder->items()->create([
            'commodity_id' => $commodity->id,
            'count' => 2,
        ]);

        // 单单筛选
        $response = $this->signIn($this->user)->get(
            route('home.outbound-orders.index', [
                'queryIsMultiOrder' => false,
                'warehouseId' => $singleOrder->warehouse_id,
            ])
        );
        $response->assertSee($singleOrder->id)
            ->assertDontSee($multiOrder->id);

        // 多单筛选
        $response = $this->signIn($this->user)->get(
            route('home.outbound-orders.index', [
                'queryIsMultiOrder' => 'true'
            ])
        )->assertStatus(200);

        $response->assertDontSee($singleOrder->id)
            ->assertSee($multiOrder->id);
    }

    /**
     * 正常来说，只能看到近三个月的数据
     */
    public function testIndexWhenNoFilterLimited3Months()
    {
        $order = factory(OutboundOrder::class)->create([
            'created_at' => now()->subMonths(4),
            'user_id' => $this->user->id,
            'warehouse_id' => 1,
        ]);

        $response = $this->signIn($this->user)->get(route('home.outbound-orders.index'));

        $response->assertDontSee($order->orderId);
    }


    /**
     *  sku 筛选，不受只看近期三个月的控制
     */
    public function testIndexWhenSkuFilterNotLimited3Months()
    {
        $order = factory(OutboundOrder::class)->create([
            'created_at' => now()->subMonths(3),
            'user_id' => $this->user->id,
            'warehouse_id' => 1,
        ]);

        $commodity = factory(Commodity::class)->create(['user_id' => $this->user->id]);

        $order->items()->create([
            'commodity_id' => $commodity->id,
            'count' => 1,
        ]);

        $response = $this->signIn($this->user)->get(route('home.outbound-orders.index', [
            'SKU' => $commodity->SKU,
        ]));

        $response->assertSee($order->orderId);
    }
}
