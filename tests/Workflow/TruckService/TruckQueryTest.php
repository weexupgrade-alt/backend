<?php

namespace Tests\Workflow;

use App\Models\TruckDeliveryOrder;
use App\Models\TruckQueryOrder;
use App\Services\Sender\SenderService;
use Mockery\MockInterface;
use Carbon\Carbon;
use Illuminate\Support\Facades\Validator;
use LogicException;

class TruckQueryTest extends WorkflowTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // mock sender-service
        $this->mock(SenderService::class, function (MockInterface $mock) {
            $mock->shouldReceive('email')->withAnyArgs()->andReturn([]);
        });
        // mock message service
        $this->mock('message_server', function (MockInterface $mock) {
            $mock->shouldReceive('createMessage')->withAnyArgs()->andReturn([]);
        });
    }
    /**
     * A basic feature test example.
     *
     * @return void
     */
    public function test_query_process()
    {
        $this->withoutExceptionHandling();
        // 询价单已创建
        $response = $this->requestWithUser()->postJson(route("truck.queries.store"), [
            'dock' => 'Los Angeles/Long Beach',
            'zipcode' => '90732',
            'country' => 'US',
            'city' => 'Chicago',
            'state' => 'IL',
            'address' => '4401 Eucalyptus Ave',
            'containerStandard' => '20GP',
            'liveOrDrop' => 'live',
            'entryCount' => 1,
            'weight' => 2000,
            'isDangerous' => false,
            'predictedDeliveryStart' => Carbon::now('Asia/shanghai')->addDay(),
        ])->assertStatus(200);
        $order_id = $response->decodeResponseJson()['data']['orderId'];
        $order = TruckQueryOrder::find($order_id);
        $this->assertEquals($order['status'], TruckQueryOrder::STATE_DRAFT);

        // 提交询价
        $this->requestWithUser()->patchJson(route("truck.queries.update", ['query'=> $order_id]), [
            'event' => 'query',
        ])->assertStatus(200);
        $order = TruckQueryOrder::find($order_id);
        $this->assertArrayHasKey('status', $order);
        // 自动回复
        $this->assertEquals($order['status'], TruckQueryOrder::STATE_AUTO_RESPONSED);

        // 送货单创建
        $response = $this->requestWithUser()->postJson(route("truck.deliveries.store"), [
            'queryId' => $order_id,
            'containerNumber' => 'TEST0000001',
            'email' => 'test@test.com',
            'arrivedAt' =>Carbon::now('Asia/Shanghai'),
        ])->assertStatus(200);
        $order = TruckQueryOrder::find($order_id);
        // 询价单已使用
        $this->assertEquals($order['status'], TruckQueryOrder::STATE_USED);
        $delivery_id = $response->decodeResponseJson()['data']['orderId'];
        $delivery = TruckDeliveryOrder::find($delivery_id);
        $this->assertEquals($delivery['state'], TruckDeliveryOrder::STATE_DRAFT);

        // 提交送货单
        $this->requestWithUser()->patchJson(route("truck.deliveries.update", ['delivery'=> $delivery_id]), [
            'event' => 'submit',
        ])->assertStatus(200);
        $delivery = TruckDeliveryOrder::find($delivery_id);
        $this->assertEquals($delivery['state'], TruckDeliveryOrder::STATE_SUBMITTED);

        // 预约送货单
        $this->requestWithAdmin()->patchJson(route("admin.truck.deliveries.update", ['delivery'=> $delivery_id]), [
            'event' => 'appoint',
            'appointed_at' => Carbon::now('Asia/Shanghai')->addDays(1)
        ])->assertStatus(200);
        $delivery = TruckDeliveryOrder::find($delivery_id);
        $this->assertEquals($delivery['state'], TruckDeliveryOrder::STATE_APPOINTED);

        // 提柜
        $this->requestWithAdmin()->patchJson(route("admin.truck.deliveries.update", ['delivery'=> $delivery_id]), [
            'event' => 'load',
            'loaded_at' => Carbon::now('Asia/Shanghai')->addDays(2)
        ])->assertStatus(200);
        $delivery = TruckDeliveryOrder::find($delivery_id);
        $this->assertEquals($delivery['state'], TruckDeliveryOrder::STATE_LOADED);

        // 送达
        $this->requestWithAdmin()->patchJson(route("admin.truck.deliveries.update", ['delivery'=> $delivery_id]), [
            'event' => 'deliver',
            'delivered_at' => Carbon::now('Asia/Shanghai')->addDays(3),
            'pod' => 'uploaded-file-path',
        ])->assertStatus(200);
        $delivery = TruckDeliveryOrder::find($delivery_id);
        $this->assertEquals($delivery['state'], TruckDeliveryOrder::STATE_DELIVERED);

        //  卸柜
        $this->requestWithAdmin()->patchJson(route("admin.truck.deliveries.update", ['delivery'=> $delivery_id]), [
            'event' => 'unload',
        ])->assertStatus(200);
        $delivery = TruckDeliveryOrder::find($delivery_id);
        $this->assertEquals($delivery['state'], TruckDeliveryOrder::STATE_UNLOADED);
        $this->assertEquals($delivery->getPrice(), 540.0);
        // unloaded_at 为系统自动赋值的时间
        $delivery->unloaded_at = Carbon::now('Asia/Shanghai')->addDays(4);
        $delivery->save();

        // 还柜
        $this->requestWithAdmin()->patchJson(route("admin.truck.deliveries.update", ['delivery'=> $delivery_id]), [
            'event' => 'return',
            'eir' => 'uploaded-file-path',
            'returned_at' => Carbon::now('Asia/Shanghai')->addDays(5),
            'chargeTable' => [
                [
                    'name' => 'TRUCK_PIER_PASS',
                    'amount' => 1,
                    'final_price'=> 75,
                ],
                [
                    'name' => 'TRUCK_SPECIAL_LOCATION_RETURN_CHARGE',
                    'final_price'=> 100.7,
                ],
            ]
        ])->assertStatus(200);
        $delivery = TruckDeliveryOrder::find($delivery_id);
        $this->assertEquals($delivery->getPrice(), 715.7);
        $this->assertEquals($delivery['state'], TruckDeliveryOrder::STATE_RETURNED);

        // 完成
        $this->requestWithAdmin()->patchJson(route("admin.truck.deliveries.update", ['delivery'=> $delivery_id]), [
            'event' => 'finish',
        ])->assertStatus(200);
        $delivery = TruckDeliveryOrder::find($delivery_id);
        $this->assertEquals($delivery->getPrice(), 715.7);
        $this->assertEquals($delivery['state'], TruckDeliveryOrder::STATE_FINISHED);
    }
}
