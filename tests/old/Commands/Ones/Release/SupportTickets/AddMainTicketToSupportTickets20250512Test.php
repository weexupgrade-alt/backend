<?php

namespace Tests\Commands\Ones\Release\SupportTickets;

use App\SupportTicket;
use App\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Console\Command;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\old\FeatureTestCase;

class AddMainTicketToSupportTickets20250512Test extends FeatureTestCase
{
    use RefreshDatabase;

    protected $user;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
        $user = User::query()->first();
        $this->user = $user;
    }

    /** @test */
    public function itExecutesTheCommandAndSavesData()
    {
        for ($i = 0; $i < 11; $i++) {
            $ticket_id = SupportTicket::calcTicketId($this->user->id);
            for ($j = 0; $j < 3; $j++) {
                factory(SupportTicket::class)->create([
                    'id' => $i * 3 + $j + 1,
                    'ticket_id' => $ticket_id,
                ]);
            }
        }

        // 运行命令
        $this->artisan('one:release:supportTickets:add-main_ticket-to-supportTickets-20250512')
            ->assertExitCode(Command::SUCCESS);
        $this->assertEquals(0, SupportTicket::query()->where('main_ticket', true)->count());

        $this->artisan('one:release:supportTickets:add-main_ticket-to-supportTickets-20250512 --save=1')
            ->assertExitCode(Command::SUCCESS);

        $this->assertEquals(11, SupportTicket::query()->where('main_ticket', true)->count());
    }
}
