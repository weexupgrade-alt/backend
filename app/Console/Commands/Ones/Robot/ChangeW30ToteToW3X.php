<?php

namespace App\Console\Commands\Ones\Robot;

use App\Models\HybridPickingOrderJob;
use App\Models\HybridPickingOrderJobPicking;
use App\Models\RobotTote;
use App\Models\RobotToteBin;
use App\Models\RobotToteType;
use Illuminate\Console\Command;

// @codingStandardsIgnoreStart
class ChangeW30ToteToW3X extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'ones:hybrid-picking:change-w30-tote-to-w3x';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '混合拣货将三十格料箱编码改为W3X';

    /**
     * Create a new command instance.
     *
     * @return void
     */
    public function __construct()
    {
        parent::__construct();
    }

    /**
     * Execute the console command.
     *
     * @return void
     */
    public function handle()
    {
        // 料格编号
        // robot_tote_bins
        // hybrid_picking_order_job_pickings
        // hybrid_picking_order_jobs

        // 料箱编号
        // robot_totes
        // hybrid_picking_order_job_pickings
        // hybrid_picking_order_jobs

        // 处理混合拣货作业
        HybridPickingOrderJob::query()
            ->where('tote_sn', 'like', 'W30%')
            ->where('label_sn', 'like', 'P30%')
            ->chunkById(500, function ($jobs) {
                foreach ($jobs as $job) {
                    $job->label_sn = str_replace('P30', 'P3X', $job->label_sn);
                    $job->tote_sn = str_replace('W30', 'W3X', $job->tote_sn);
                    $job->tote_type = str_replace('W30', 'W3X', $job->tote_type);
                    $job->save();
                }
            });

        // 处理混合拣货作业拣货记录
        HybridPickingOrderJobPicking::query()
            ->where('tote_sn', 'like', 'W30%')
            ->where('label_sn', 'like', 'P30%')
            ->chunkById(500, function ($pickings) {
                foreach ($pickings as $picking) {
                    $picking->label_sn = str_replace('P30', 'P3X', $picking->label_sn);
                    $picking->tote_sn = str_replace('W30', 'W3X', $picking->tote_sn);
                    $picking->save();
                }
            });

        // 处理料箱
        $toteType = RobotToteType::query()->where('name', '三十格料箱')->first();
        RobotTote::query()
            ->where('type_id', $toteType->id)
            ->where('tote_sn', 'like', 'W30%')
            ->chunkById(500, function ($totes) {
                foreach ($totes as $tote) {
                    $tote->tote_sn = str_replace('W30', 'W3X', $tote->tote_sn);
                    $tote->save();
                }
            });

        // 处理料格
        RobotToteBin::query()
            ->where('type_id', $toteType->id)
            ->where('label_sn', 'like', 'P30%')
            ->chunkById(500, function ($bins) {
                foreach ($bins as $bin) {
                    $bin->label_sn = str_replace('P30', 'P3X', $bin->label_sn);
                    $bin->save();
                }
            });
    }
}
// @codingStandardsIgnoreEnd
