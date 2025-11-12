<?php

namespace Tests\Commands\Ones\Release\InboundOrder;

use App\InboundOrder;
use App\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Console\Command;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\old\FeatureTestCase;

class AddLoadTypeToInboundOrder20250214Test extends FeatureTestCase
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
            factory(InboundOrder::class)->create([
                'user_id' => $this->user->id,
                'warehouse_id' => 1,
                'entry_type' => InboundOrder::TYPE_FULL,
                'load_type' => null,
            ]);
        }

        // 运行命令
        $this->artisan('one:release:inboundOrder:add-loadType-to-inboundOrder-20250214')
            ->assertExitCode(Command::SUCCESS);
        $this->assertEquals(11, InboundOrder::query()->whereNull('load_type')->where('entry_type', InboundOrder::TYPE_FULL)->count());

        $this->artisan('one:release:inboundOrder:add-loadType-to-inboundOrder-20250214 --save=1')
            ->assertExitCode(Command::SUCCESS);

        $this->assertEquals(0, InboundOrder::query()->whereNull('load_type')->where('entry_type', InboundOrder::TYPE_FULL)->count());
    }
}
