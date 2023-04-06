<?php

namespace Tests\Commands\Sys;

use App\BulkOutboundOrder;
use App\Console\Commands\Sys\SystemReconcile;
use App\OutboundOrder;
use App\ReconcileLog;
use App\ReturnOrder;
use App\Services\Notify\Feishu;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class SystemReconcileTest extends TestCase
{
    use DatabaseTransactions;

    /**
     * 测试检查原始订单流水是否有问题
     * @group zpc-test
     * @test
     * @return void
     */
    public function testItCheckChargeDetail(): void
    {
        // mock user_panel service 数据
        $this->mock("user_panel", function ($mock) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
            $mock->shouldReceive('getVendorConfig')->withAnyArgs();
        });
        // mock Fei Shu 通知
        $this->mock(Feishu::class, function ($mock) {
            $mock->shouldReceive('sendNotifyText')->withAnyArgs();
        });

        $arrFactory = [
            factory(ReturnOrder::class)->create([
                'state' => 'confirmed',
                'warehouse_id' => 2,
                'price_table' => json_decode('{"items":[{"name":"\u8fd0\u8d39","base":14.81,"operation":{"discount":{"value":null,"operator":"*"}},"addtion":[],"logMeta":[],"price":0.00},{"name":"\u5904\u7406\u8d39","base":1,"operation":{"discount":{"value":0.8,"operator":"*"}},"addtion":[],"logMeta":[],"price":0.00}],"sum":15.61}')
            ]),
            // 折扣为 0
            factory(ReturnOrder::class)->create([
                'state' => ReturnOrder::STATE_FINISHED,
                'warehouse_id' => 1,
                'price_table' => json_decode('{"items":[{"name":"\u8fd0\u8d39","base":14.81,"operation":{"discount":{"value":0,"operator":"*"}},"addtion":[],"logMeta":[],"price":0.00},{"name":"\u5904\u7406\u8d39","base":1,"operation":{"discount":{"value":0.8,"operator":"*"}},"addtion":[],"logMeta":[],"price":0.00}],"sum":15.61}')
            ]),
            // base 为 0
            factory(ReturnOrder::class)->create([
                'state' => ReturnOrder::STATE_FINISHED,
                'warehouse_id' => 1,
                'price_table' => json_decode('{"items":[{"name":"\u8fd0\u8d39","base":0,"operation":{"discount":{"value":null,"operator":"*"}},"addtion":[],"logMeta":[],"price":0.00},{"name":"\u5904\u7406\u8d39","base":1,"operation":{"discount":{"value":0.8,"operator":"*"}},"addtion":[],"logMeta":[],"price":0.00}],"sum":15.61}')
            ]),
            // base 为 0
            factory(ReturnOrder::class)->create([
                'state' => ReturnOrder::STATE_FINISHED,
                'warehouse_id' => 1,
                'price_table' => json_decode('{"items":0,"sum":15.61}')
            ]),
            // 去完
            factory(ReturnOrder::class)->create([
                'state' => ReturnOrder::STATE_FINISHED,
                'warehouse_id' => 1,
                'price_table' => []
            ]),
            // 去除折扣信息
            factory(ReturnOrder::class)->create([
                'state' => ReturnOrder::STATE_FINISHED,
                'warehouse_id' => 1,
                'price_table' => json_decode('{"items":[{"name":"\u8fd0\u8d39","base":14.81,"addtion":[],"logMeta":[],"price":0.00},{"name":"\u5904\u7406\u8d39","base":1,"operation":{"discount":{"value":0.8,"operator":"*"}},"addtion":[],"logMeta":[],"price":0.00}],"sum":15.61}')
            ]),
            // 去掉price
            factory(ReturnOrder::class)->create([
                'state' => ReturnOrder::STATE_FINISHED,
                'warehouse_id' => 1,
                'price_table' => json_decode('{"items":[{"name":"\u8fd0\u8d39","base":14.81,"operation":{"discount":{"value":null,"operator":"*"}},"addtion":[],"logMeta":[],"price":0.00},{"name":"\u5904\u7406\u8d39","base":1,"operation":{"discount":{"value":0.8,"operator":"*"}},"addtion":[],"logMeta":[]}],"sum":15.61}')
            ]),
            // 去掉base
            factory(ReturnOrder::class)->create([
                'state' => ReturnOrder::STATE_FINISHED,
                'warehouse_id' => 1,
                'price_table' => json_decode('{"items":[{"name":"\u8fd0\u8d39","operation":{"discount":{"value":null,"operator":"*"}},"addtion":[],"logMeta":[],"price":0.00},{"name":"\u5904\u7406\u8d39","base":1,"operation":{"discount":{"value":0.8,"operator":"*"}},"addtion":[],"logMeta":[],"price":0.00}],"sum":15.61}')
            ]),
            factory(OutboundOrder::class)->create([
                'state' => OutboundOrder::STATE_FINISHED,
                'warehouse_id' => 1,
                'price_table' => json_decode('{"items":[{"name":"\u8fd0\u8d39","base":14.81,"operation":{"discount":{"value":0.00,"operator":"*"}},"addtion":[],"logMeta":[],"price":14.81},{"name":"\u5904\u7406\u8d39","base":1,"operation":{"discount":{"value":0.8,"operator":"*"}},"addtion":[],"logMeta":[],"price":0.8}],"sum":15.61}')
            ]),
            factory(BulkOutboundOrder::class)->create([
                'state' => BulkOutboundOrder::STATE_FINISHED,
                'warehouse_id' => 1,
                'price_table' => json_decode('{"items":[{"name":"\u8fd0\u8d39","base":14.81,"operation":{"discount":{"value":0.00,"operator":"*"}},"addtion":[],"logMeta":[],"price":14.81},{"name":"\u5904\u7406\u8d39","base":1,"operation":{"discount":{"value":0.8,"operator":"*"}},"addtion":[],"logMeta":[],"price":0.8}],"sum":15.61}')
            ])
        ];
        // 填充数据
        foreach ($arrFactory as $order) {
            $order->state = ReturnOrder::STATE_FINISHED;
            $order->save();
        }

        $obj = new SystemReconcile();
        $obj->handle();

        $logs = ReconcileLog::query()->where('created_at', '>=', now()->startOfDay())->get();
        dd($logs->toArray());
        $this->assertEquals(10, $logs->count());
    }
}
