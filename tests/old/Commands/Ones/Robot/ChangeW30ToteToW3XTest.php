<?php

namespace Tests\Commands\Ones\Robot;

use App\Models\HybridPickingOrderJob;
use App\Models\HybridPickingOrderJobPicking;
use App\Models\RobotTote;
use App\Models\RobotToteBin;
use App\Models\RobotToteType;
use App\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Console\Command;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\old\FeatureTestCase;

// @codingStandardsIgnoreStart
class ChangeW30ToteToW3XTest extends FeatureTestCase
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
        $type = factory(RobotToteType::class)->create([
            'name' => '三十格料箱',
        ]);

        factory(RobotTote::class)
            ->create([
                'type_id' => $type->id,
                'tote_sn' => 'W30001',
                'warehouse_id' => 1,
            ]);

        factory(RobotToteBin::class)
            ->create([
                'type_id' => $type->id,
                'label_sn' => 'P3000101',
                'warehouse_id' => 1,
            ]);

        factory(HybridPickingOrderJob::class)
            ->create([
                'warehouse_id' => 1,
                'tote_sn' => 'W30001',
                'label_sn' => 'P3000101',
                'tote_type' => 'W30',
            ]);

        factory(HybridPickingOrderJobPicking::class)
            ->create([
                'tote_sn' => 'W30001',
                'label_sn' => 'P3000101',
            ]);


        // 运行命令
        $this->artisan('ones:hybrid-picking:change-w30-tote-to-w3x')->assertExitCode(Command::SUCCESS);

        // @codingStandardsIgnoreLine
        $this->assertEquals(
            1,
            RobotTote::query()
                ->where('type_id', $type->id)
                ->where('warehouse_id', 1)
                ->where('tote_sn', 'like', 'W3X%')
                ->count()
        );

        $this->assertEquals(
            1,
            RobotToteBin::query()
                ->where('type_id', $type->id)
                ->where('warehouse_id', 1)
                ->where('label_sn', 'like', 'P3X%')
                ->count()
        );

        $this->assertEquals(
            1,
            HybridPickingOrderJob::query()
                ->where('tote_sn', 'like', 'W3X%')
                ->where('tote_type', 'W3X')
                ->where('label_sn', 'like', 'P3X%')
                ->count()
        );

        $this->assertEquals(
            1,
            HybridPickingOrderJobPicking::query()
                ->where('tote_sn', 'like', 'W3X%')
                ->where('label_sn', 'like', 'P3X%')
                ->count()
        );
    }
}
// @codingStandardsIgnoreEnd
