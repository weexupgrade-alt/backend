<?php

namespace Tests\Workflow;

use App\BulkWarehouseEntry;
use App\Models\TruckInboundOrder;
use App\Models\TruckOutboundOrder;
use App\Warehouse;
use App\User;
use Mockery\MockInterface;
use Carbon\Carbon;
use Illuminate\Support\Facades\Validator;
use LogicException;

class TruckInboundTest extends WorkflowTestCase
{
    public function insert_basic_data()
    {
        $this->withoutExceptionHandling();
        // 开启对应仓库的卡车服务
        Warehouse::find(1)->update(['has_truck_service' => true]);
        // 至美通大宗头程
        $entry_id = factory(BulkWarehouseEntry::class)->create()->entryId;
        // 创建库内操作单
        $response = $this->requestWithUser()->postJson(route("truck.inbound-orders.store"), [
            'inbound_type' => 'full',
            'container_number' => 'ASDF1234567',
            'warehouse_id' => 1,
            'outbound_orders' => [
                [ // 快递，配送至私人地址
                    "count"=> 36,
                    "volume"=> 99.12,
                    "actual_weight"=> 1000,
                    "shipping_mark"=> "0923IS11",
                    "outbound_type"=> "express",
                    "is_custom"=> true,
                    "tracking_number"=> "trackingnumber123",
                    "country"=> "US",
                    "state"=> "IL",
                    "city"=> "Chicago",
                    "street1"=> "test address",
                    "postal_code"=> "90051",
                    'phone' => "8613888123123"
                ],
                [ // 卡派，配送至亚马逊
                    "count"=> 100,
                    "volume"=> 20.12,
                    "actual_weight"=> 3033.99,
                    "shipping_mark"=> "90SDF911",
                    "outbound_type"=> "truck",
                    "is_custom"=> false,
                    "warehouse_code" => 'BHM1',
                    "amazon_ref" => '912ASQ11',
                    "shipment_id" => 'FBA123456789',
                    "country"=> "US",
                    "state"=> "AL",
                    "city"=> "Bessemer",
                    "street1"=> "975 Power Plant Road",
                    "postal_code"=> "35022",
                    "email" => "test@test.com",
                ],
                [ // 卡派，至美通头程
                    "count"=> 200,
                    "volume"=> 90.12,
                    "actual_weight"=> 9999.99,
                    "shipping_mark"=> "12QW1234",
                    "outbound_type"=> "truck",
                    "is_custom"=> false,
                    "zipto_ref"=> $entry_id,
                ],
            ]
        ])->assertStatus(200);
        $inbound_id = $response->decodeResponseJson()['data']['id'];
        $inbound_order = TruckInboundOrder::find($inbound_id);
        $outbound_order_count = TruckOutboundOrder::where('inbound_id', $inbound_id)->count();
        $this->assertEquals($inbound_order->currentState(), TruckInboundOrder::STATE_DRAFT);
        $this->assertEquals($outbound_order_count, 3);
        // 提交库内操作单
        $response = $this->requestWithUser()->patchJson(route("truck.inbound-orders.update", ['inbound_order'=> $inbound_id]), [
            'event' => 'submit',
        ])->assertStatus(200);
        $outbound_order = TruckInboundOrder::find($inbound_id);
        $this->assertEquals($outbound_order->currentState(), TruckInboundOrder::STATE_SUBMITTED);
        return $inbound_id;
    }
    public function test_client_process()
    {
        $inbound_id = $this->insert_basic_data();
        // CLIENT 暂扣操作条目
        $outbound_orders = TruckOutboundOrder::where('inbound_id', $inbound_id)->get();
        foreach ($outbound_orders as $outbound) {
            $this->assertEquals($outbound->currentState(), TruckOutboundOrder::STATE_WAITING);
            $this->requestWithUser()->patchJson(route("truck.outbound-orders.update", ['outbound_order'=> $outbound['id']]), [
                'event' => 'request_pause'
            ])->assertStatus(200);
        }
        // HOST 确认暂停
        $outbound_orders = TruckOutboundOrder::where('inbound_id', $inbound_id)->get();
        $inbound_order = TruckInboundOrder::find($inbound_id);
        $inbound_order->plan_shipping_time = Carbon::now();
        $inbound_order->actual_shipping_time = Carbon::now();
        $inbound_order->save();
        foreach ($outbound_orders as $outbound) {
            $this->assertEquals($outbound->currentState(), TruckOutboundOrder::STATE_REQUEST_PAUSE);
            $outbound->runEvent('confirm_pause');
        }
        // CLIENT 恢复暂扣
        $outbound_orders = TruckOutboundOrder::where('inbound_id', $inbound_id)->get();
        foreach ($outbound_orders as $outbound) {
            $this->assertEquals($outbound->currentState(), TruckOutboundOrder::STATE_PAUSED);
            $this->requestWithUser()->patchJson(route("truck.outbound-orders.update", ['outbound_order'=> $outbound['id']]), [
                'event' => 'continue'
            ])->assertStatus(200);
        }
        // 校验暂扣状态
        $outbound_orders = TruckOutboundOrder::where('inbound_id', $inbound_id)->get();
        foreach ($outbound_orders as $outbound) {
            $this->assertEquals($outbound->currentState(), TruckOutboundOrder::STATE_WAITING);
        }
    }
    public function test_admin_process()
    {
        $inbound_id = $this->insert_basic_data();
        // HOST 更新入库时间
        $this->requestWithAdmin()->patchJson(route("admin.truck.inbound-orders.update", ['inbound_order'=> $inbound_id]), [
            'plan_shipping_time' => Carbon::now('Asia/Shanghai')->subDays(11),
            'actual_shipping_time' => Carbon::now('Asia/Shanghai')->subDays(10),
            'truck_unloading' => 1000,
        ])->assertStatus(200);
        // CLIENT 请求暂扣
        $outbound_orders = TruckOutboundOrder::where('inbound_id', $inbound_id)->get();
        foreach ($outbound_orders as $outbound) {
            $this->assertEquals($outbound->currentState(), TruckOutboundOrder::STATE_WAITING);
            $outbound->runEvent('request_pause');
        }
        // HOST 操作确认暂停
        $outbound_orders = TruckOutboundOrder::where('inbound_id', $inbound_id)->get();
        foreach ($outbound_orders as $outbound) {
            $this->assertEquals($outbound->currentState(), TruckOutboundOrder::STATE_REQUEST_PAUSE);
            $this->requestWithAdmin()->patchJson(route("admin.truck.outbound-orders.update", ['outbound_order'=> $outbound['id']]), [
                'event' => 'confirm_pause'
            ])->assertStatus(200);
        }
        // CLIENT 请求恢复
        $outbound_orders = TruckOutboundOrder::where('inbound_id', $inbound_id)->get();
        foreach ($outbound_orders as $outbound) {
            $this->assertEquals($outbound->currentState(), TruckOutboundOrder::STATE_PAUSED);
            $outbound->runEvent('continue');
        }
        // HOST 操作清点操作条目
        $outbound_orders = TruckOutboundOrder::where('inbound_id', $inbound_id)->get();
        foreach ($outbound_orders as $outbound) {
            $this->assertEquals($outbound->currentState(), TruckOutboundOrder::STATE_WAITING);
            $this->requestWithAdmin()->patchJson(route("admin.truck.outbound-orders.update", ['outbound_order'=> $outbound['id']]), [
                'event' => 'sort'
            ])->assertStatus(200);
        }
        // HOST 操作准备发货
        $outbound_orders = TruckOutboundOrder::where('inbound_id', $inbound_id)->get();
        foreach ($outbound_orders as $outbound) {
            $this->assertEquals($outbound->currentState(), TruckOutboundOrder::STATE_SORTED);
            $request_data = ['event' => 'ready'];
            if ($outbound['outbound_type'] == TruckOutboundOrder::TYPE_TRUCK) {
                $request_data['pallet_count'] = 1;
                $request_data['pallet_size'] = '48,40,20';
                $request_data['pallet_time'] = Carbon::now('Asia/Shanghai')->addHours(3);
            }
            $this->requestWithAdmin()->patchJson(route("admin.truck.outbound-orders.update", ['outbound_order'=> $outbound['id']]), $request_data)->assertStatus(200);
        }
        // HOST 操作发货完成
        $outbound_orders = TruckOutboundOrder::where('inbound_id', $inbound_id)->get();
        foreach ($outbound_orders as $outbound) {
            $this->assertEquals($outbound->currentState(), TruckOutboundOrder::STATE_WAITING_FOR_SHIP);
            $request_data = [
                'event' => 'finish',
                'drayage' => 100,
                'charge_details' => [
                    [
                        'name' => 'TRUCK_STORAGE',
                        'amount' => 10,
                    ]
                ],
            ];
            if ($outbound['outbound_dest'] == TruckOutboundOrder::DEST_AMAZON) {
                $request_data['plan_fba_time'] = Carbon::now('Asia/Shanghai')->addHours(4);
                $request_data['actual_fba_time'] = Carbon::now('Asia/Shanghai')->addHours(5);
            }
            if ($outbound['outbound_type'] == TruckOutboundOrder::TYPE_TRUCK) {
                $request_data['proof_of_delivery'] = ['delivery_file_path'];
            }
            $this->requestWithAdmin()->patchJson(route("admin.truck.outbound-orders.update", ['outbound_order'=> $outbound['id']]), $request_data)->assertStatus(200);
        }
        // 检查操作条目及母单是否都已完成
        $outbound_orders = TruckOutboundOrder::where('inbound_id', $inbound_id)->get();
        foreach ($outbound_orders as $outbound) {
            $this->assertEquals($outbound->currentState(), TruckOutboundOrder::STATE_FINISHED);
        }
        $inbound = TruckInboundOrder::find($inbound_id);
        $this->assertEquals($inbound->currentState(), TruckInboundOrder::STATE_FINISHED);
    }
}
