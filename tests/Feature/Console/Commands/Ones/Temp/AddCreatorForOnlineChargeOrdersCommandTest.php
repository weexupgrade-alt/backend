<?php

namespace Tests\Feature\Console\Commands\Ones\Temp;

use App\ChargeOrder;
use App\User;
use Tests\UnitTestCase;

//@codingStandardsIgnoreStart
class AddCreatorForOnlineChargeOrdersCommandTest extends UnitTestCase
{

    public function testHandle()
    {
        // 1. 准备数据
        $user = factory(User::class)->create();

        // group 1: online charge orders with null creator_id
        $order1 = factory(ChargeOrder::class)->create([
            'charge_type' => 'online',
            'creator_id' => null,
            'creator_type' => null,
            'user_id' => $user->id,
        ]);

        // group 2: online charge orders with creator_id already set
        $order2 = factory(ChargeOrder::class)->create([
            'charge_type' => 'online',
            'creator_id' => $user->id,
            'creator_type' => User::class,
            'user_id' => $user->id,
        ]);

        // group 3: non-online charge orders with null creator_id
        $order3 = factory(ChargeOrder::class)->create([
            'charge_type' => 'offline',
            'creator_id' => null,
            'creator_type' => null,
            'user_id' => $user->id,
        ]);

        // 2. 运行命令
        $this->artisan('ones:temp:add-creator-for-online-charge-orders');

        // 3. 断言
        $order1->refresh();
        $this->assertEquals($user->id, $order1->creator_id);
        $this->assertEquals(User::class, $order1->creator_type);

        $order2->refresh();
        $this->assertEquals($user->id, $order2->creator_id);
        $this->assertEquals(User::class, $order2->creator_type);

        $order3->refresh();
        $this->assertNull($order3->creator_id);
        $this->assertNull($order3->creator_type);

        // 无需更新
        $this->artisan('ones:temp:add-creator-for-online-charge-orders')->expectsOutput("无需更新在线充值订单创建者");
    }
}
