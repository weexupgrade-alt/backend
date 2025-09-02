<?php

namespace Tests\Commands\Ones\Robot;

use App\Models\RobotTote;
use App\Models\RobotToteBin;
use App\Models\RobotToteType;
use App\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Console\Command;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\FeatureTestCase;

class AddW30TotesTest extends FeatureTestCase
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
        // 运行命令
        $this->artisan('ones:hybrid-picking:add-w30-totes', [
            '--toteCount' => 10,
        ])->assertExitCode(Command::SUCCESS);

        // @codingStandardsIgnoreLine
        $type = RobotToteType::query()->where('name', '三十格料箱')->first();
        $this->assertEquals(
            10,
            RobotTote::query()
                ->where('type_id', $type->id)
                ->where('warehouse_id', 1)
                ->where('tote_sn', 'like', 'W30%')
                ->count()
        );

        $this->assertEquals(
            10 * 30,
            RobotToteBin::query()
                ->where('type_id', $type->id)
                ->where('warehouse_id', 1)
                ->where('label_sn', 'like', 'P30%')
                ->count()
        );
    }
}
