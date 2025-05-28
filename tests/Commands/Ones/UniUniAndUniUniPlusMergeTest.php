<?php

namespace Tests\Commands\Ones;

use App\OutboundOrder;
use App\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Console\Command;
use Tests\FeatureTestCase;

class UniUniAndUniUniPlusMergeTest extends FeatureTestCase
{
    protected $command;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([
            'credit' => 1000,
            'balance' => 1000,
        ]);
        $user = User::query()->first();
        $this->user = $user;
    }

    /**
     * @group UniUniAndUniUniPlusMergeTest-testHandle
     * 测试存在订单时正确更新 shipping_channel_key
     */
    public function testHandle()
    {
        $order1 = factory(OutboundOrder::class)->create(['shipping_channel_key' => 'UNIUNI_PLUS','user_id' => 80000]);
        $order2 = factory(OutboundOrder::class)->create(['shipping_channel_key' => 'UNIUNI_PLUS','user_id' => 80000]);

        // 执行命令
        $this->artisan('one:uniuni-and-uniuni-plus-merge --save=1')->assertExitCode(Command::SUCCESS);
        $order1->refresh();
        $order2->refresh();
        $this->assertEquals('UNIUNI', $order1->shipping_channel_key);
        $this->assertEquals('UNIUNI', $order2->shipping_channel_key);
    }
}
