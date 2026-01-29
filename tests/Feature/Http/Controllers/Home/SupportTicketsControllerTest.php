<?php

namespace Tests\Feature\Http\Controllers\Home;

use App\SupportTicket;
use Tests\FeatureTestCase;
use Tests\Traits\SignIn;

class SupportTicketsControllerTest extends FeatureTestCase
{
    use SignIn;

    /**
     * 用户端默认只能看到近三个月的数据
     */
    public function testIndexWhenNoFilterLimited3Months()
    {
        $this->signIn($this->user);

        $ticketToday = factory(SupportTicket::class)->create([
            'user_id' => $this->user->id,
            'main_ticket' => true,
        ]);

        $ticketAgo = factory(SupportTicket::class)->create([
            'user_id' => $this->user->id,
            'main_ticket' => true,
            'created_at' => now()->subMonths(4),
        ]);

        $response = $this->getJson(route('home.support-tickets.index'));

        $response->assertSee((string)$ticketToday->id)
            ->assertDontSee((string)$ticketAgo->id);
    }

    /**
     * 用户端工单号筛选不再只看三个月
     */
    public function testIndexWhenTicketFilterNotLimited3Months()
    {
        $this->signIn($this->user);

        $ticketToday = factory(SupportTicket::class)->create([
            'user_id' => $this->user->id,
            'main_ticket' => true,
        ]);

        $ticketAgo = factory(SupportTicket::class)->create([
            'user_id' => $this->user->id,
            'main_ticket' => true,
            'created_at' => now()->subMonths(4),
        ]);

        $response = $this->getJson(route('home.support-tickets.index', [
            'queryTicketIds' => $ticketToday->ticket_id . ',' . $ticketAgo->ticket_id,
        ]));

        $response->assertSee((string)$ticketToday->id)
            ->assertSee((string)$ticketAgo->id);
    }
}
