<?php

namespace Commands\Sys\Sync;

use App\ReturnOrder;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\Http;
use Tests\FeatureTestCase;
use Tests\TestCase;

class SyncAliOrdersLogisticsTest extends FeatureTestCase
{
    // 回滚测试数据
    use DatabaseTransactions;
    use WithFaker;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
    }

    public function testHandle()
    {
        $order = factory(ReturnOrder::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
            'created_at' => now(),
            'source' => ReturnOrder::SOURCE_ALI,
        ]);
        $order->state = ReturnOrder::STATE_CONFIRMED;
        $order->save();

        Http::fake([
            config('services.logistics.server_uri') . '/*' => Http::response([
                'status' => '送达',
                'status_time' => now()->toDateTimeString(),
            ], 200),
        ]);
        $this->artisan('sys:sync:ali-order-logistics')->assertExitCode(0);

        // 断言物流状态已更新
        $order->refresh();
        $this->assertEquals($order->extend_info['logistics'][0]['status'], '送达');
    }
}
