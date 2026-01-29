<?php

namespace Tests\Feature\Http\Controllers\Admin;

use App\SupportTicket;
use App\Warehouse;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\FeatureTestCase;
use Tests\Traits\SignIn;

class SupportTicketsControllerTest extends FeatureTestCase
{
    // 方便生成fake数据
    use WithFaker;
    // 方便登录
    use SignIn;

    /**
     * host 端默认只能看到近三个月的数据
     */
    public function testIndexWhenNoFilterLimited3Months()
    {
        $ticketToday = factory(SupportTicket::class)->create([
            'user_id' => $this->user->id,
            'main_ticket' => true,
        ]);

        $ticketAgo = factory(SupportTicket::class)->create([
            'user_id' => $this->user->id,
            'main_ticket' => true,
            'created_at' => now()->subMonths(4),
        ]);

        $response = $this->adminSignIn()->get(route('admin.support-tickets.index', [
            'userId' => $this->user->id,
        ]));

        $response->assertSee((string)$ticketToday->id)
            ->assertDontSee((string)$ticketAgo->id);
    }

    /**
     * host 端工单号筛选不再只看三个月
     */
    public function testIndexWhenTicketFilterNotLimited3Months()
    {
        $ticketToday = factory(SupportTicket::class)->create([
            'user_id' => $this->user->id,
            'main_ticket' => true,
        ]);

        $ticketAgo = factory(SupportTicket::class)->create([
            'user_id' => $this->user->id,
            'main_ticket' => true,
            'created_at' => now()->subMonths(4),
        ]);

        $response = $this->adminSignIn()->get(route('admin.support-tickets.index', [
            'userId' => $this->user->id,
            'queryTicketIds' => $ticketToday->ticket_id . ',' . $ticketAgo->ticket_id,
        ]));

        $response->assertSee((string)$ticketToday->id)
            ->assertSee((string)$ticketAgo->id);
    }

    /**
     * @test
     * @group test-support-ticket-compensate
     * @return void
     */
    public function testCompensate()
    {
        $supportTicket = new SupportTicket();
        $supportTicket->user_id = 80000;
        $supportTicket->sender_id = 123123;
        $supportTicket->receiver_id = 123123;
        $supportTicket->title = '测试';
        $supportTicket->content = '测试工单';
        $supportTicket->ticket_id = '234234';
        $supportTicket->save();

        // 断言是否传递币种参数
        $response = $this->adminSignIn()->post(route('admin.support-tickets.compensate', $supportTicket->id), [
           'money' => 10,
        ]);
        $response->assertStatus(422);
        // 断言错误的币种
        $response = $this->adminSignIn()->post(route('admin.support-tickets.compensate', $supportTicket->id), [
            'money' => 10,
            'currency' => 'ZXC',
        ]);
        $response->assertStatus(422);

        // 正常请求
        $response = $this->adminSignIn()->post(route('admin.support-tickets.compensate', $supportTicket->id), [
            'money' => 10,
            'currency' => Warehouse::CURRENCY_USD,
        ]);
        $response->assertOk();
        $response = $this->adminSignIn()->post(route('admin.support-tickets.compensate', $supportTicket->id), [
            'money' => 10,
            'currency' => Warehouse::CURRENCY_CAD,
        ]);
        $response->assertOk();
    }
}
