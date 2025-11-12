<?php

namespace Tests\Commands\Ones\Release\SupportTickets;

use App\SupportTicket;
use App\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Console\Command;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\old\FeatureTestCase;

class ChangeSupportTicketsCategoryFromNameToKey20250614Test extends FeatureTestCase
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
        foreach (SupportTicket::categories() as $category) {
            if (!empty($category['subCategories'])) {
                foreach ($category['subCategories'] as $subCategory) {
                    factory(SupportTicket::class)->create([
                        'catgory' => $category['name'],
                        'subcatgory' => $subCategory['name'],
                        'main_ticket' => true,
                    ]);

                    factory(SupportTicket::class)->create([
                        'catgory' => $category['name_en'],
                        'subcatgory' => $subCategory['name_en'],
                        'main_ticket' => true,
                    ]);
                }
            } else {
                factory(SupportTicket::class)->create([
                    'catgory' => $category['name'],
                    'main_ticket' => true,
                    'subcatgory' => null,
                ]);

                factory(SupportTicket::class)->create([
                    'catgory' => $category['name_en'],
                    'main_ticket' => true,
                    'subcatgory' => null,
                ]);
            }
        }

        // 运行命令
        $this->artisan('one:release:supportTickets:change-support-tickets-category-from-name-to-key-20250614 --save=1')
            ->assertExitCode(Command::SUCCESS);


        foreach (SupportTicket::categories() as $key => $category) {
            if (!empty($category['subCategories'])) {
                foreach ($category['subCategories'] as $subKey => $subCategory) {
                    $this->assertEquals(2, SupportTicket::query()->where('catgory', $key)->where('subcatgory', $subKey)->count());
                }
            } else {
                $this->assertEquals(2, SupportTicket::query()->where('catgory', $key)->count());
            }
        }

        $this->artisan('one:release:supportTickets:add-main_ticket-to-supportTickets-20250512')
            ->assertExitCode(Command::SUCCESS);
    }
}
