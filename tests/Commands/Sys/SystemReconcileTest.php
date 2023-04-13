<?php

namespace Tests\Commands\Sys;

use App\BulkOutboundOrder;
use App\ChargeDetail;
use App\Console\Commands\Sys\SystemReconcile;
use App\OutboundOrder;
use App\ReconcileLog;
use App\ReturnOrder;
use Illuminate\Console\Command;
use Illuminate\Console\Concerns\InteractsWithIO;
use Illuminate\Console\OutputStyle;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Mockery;
use Tests\TestCase;
use function Clue\StreamFilter\fun;

class SystemReconcileTest extends TestCase
{
    use DatabaseTransactions;
    /**
     * 测试检查原始订单流水是否有问题
     * @test
     * @return void
     */
    public function it_check_charge_detail()
    {
        // mock user_panel service 数据
        $this->mock("user_panel", function ($mock) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
            $mock->shouldReceive('getVendorConfig')->withAnyArgs();
        });

        // 填充数据
        $ReturnOrder = factory(ReturnOrder::class)->create([
            'state' => ReturnOrder::STATE_FINISHED,
            'warehouse_id' => 1,
            'price_table' => json_decode('{"items":[{"name":"\u8fd0\u8d39","base":14.81,"operation":{"discount":{"value":null,"operator":"*"}},"addtion":[],"logMeta":[],"price":14.81},{"name":"\u5904\u7406\u8d39","base":1,"operation":{"discount":{"value":0.8,"operator":"*"}},"addtion":[],"logMeta":[],"price":0.8}],"sum":15.61}')
        ]);
        $OutboundOrder = factory(OutboundOrder::class)->create([
            'state' => OutboundOrder::STATE_FINISHED,
            'warehouse_id' => 1,
            'price_table' => json_decode('{"items":[{"name":"\u8fd0\u8d39","base":14.81,"operation":{"discount":{"value":null,"operator":"*"}},"addtion":[],"logMeta":[],"price":14.81},{"name":"\u5904\u7406\u8d39","base":1,"operation":{"discount":{"value":0.8,"operator":"*"}},"addtion":[],"logMeta":[],"price":0.8}],"sum":15.61}')
        ]);
        $BulkOutboundOrder = factory(BulkOutboundOrder::class)->create([
            'state' => BulkOutboundOrder::STATE_FINISHED,
            'warehouse_id' => 1,
            'price_table' => json_decode('{"items":[{"name":"\u8fd0\u8d39","base":14.81,"operation":{"discount":{"value":null,"operator":"*"}},"addtion":[],"logMeta":[],"price":14.81},{"name":"\u5904\u7406\u8d39","base":1,"operation":{"discount":{"value":0.8,"operator":"*"}},"addtion":[],"logMeta":[],"price":0.8}],"sum":15.61}')
        ]);

        $obj = new SystemReconcile();
        $obj->checkChargeDetail();

        $logs = ReconcileLog::query()->where('created_at', '>=', now()->startOfDay())->get();
        $this->assertEquals(0, $logs->count());
    }
}
