<?php

namespace Tests\Commands\Ones\Robot;

use App\Models\RobotTote;
use App\Models\RobotToteBin;
use App\Models\RobotToteType;
use App\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Console\Command;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\old\FeatureTestCase;

// @codingStandardsIgnoreStart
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
        $this->artisan('ones:hybrid-picking:add-w30-totes')
            ->expectsQuestion('请输入料箱名称', '三十格料箱')
            ->expectsQuestion('请输入料箱数量', 10)
            ->expectsQuestion('请输入料箱前缀', 'W3X')
            ->expectsQuestion('请输入料格前缀', 'P3X')
            ->expectsQuestion('请输入料格数量', 30)
            ->assertExitCode(Command::SUCCESS);

        // @codingStandardsIgnoreLine
        $type = RobotToteType::query()->where('name', '三十格料箱')->first();
        $this->assertEquals(
            10,
            RobotTote::query()
                ->where('type_id', $type->id)
                ->where('warehouse_id', 1)
                ->where('tote_sn', 'like', 'W3X%')
                ->count()
        );

        $this->assertEquals(
            10 * 30,
            RobotToteBin::query()
                ->where('type_id', $type->id)
                ->where('warehouse_id', 1)
                ->where('label_sn', 'like', 'P3X%')
                ->count()
        );

        // 运行命令
        $this->artisan('ones:hybrid-picking:add-w30-totes')
            ->expectsQuestion('请输入料箱名称', '九十格料箱')
            ->expectsQuestion('请输入料箱数量', 3)
            ->expectsQuestion('请输入料箱前缀', 'W9X')
            ->expectsQuestion('请输入料格前缀', 'P9X')
            ->expectsQuestion('请输入料格数量', 90)
            ->assertExitCode(Command::SUCCESS);

        // @codingStandardsIgnoreLine
        $type = RobotToteType::query()->where('name', '九十格料箱')->first();
        $this->assertEquals(
            3,
            RobotTote::query()
                ->where('type_id', $type->id)
                ->where('warehouse_id', 1)
                ->where('tote_sn', 'like', 'W9X%')
                ->count()
        );

        $this->assertEquals(
            3 * 90,
            RobotToteBin::query()
                ->where('type_id', $type->id)
                ->where('warehouse_id', 1)
                ->where('label_sn', 'like', 'P9X%')
                ->count()
        );
    }
}
// @codingStandardsIgnoreEnd
