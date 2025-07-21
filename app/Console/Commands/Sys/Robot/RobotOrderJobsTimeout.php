<?php

namespace App\Console\Commands\Sys\Robot;

use App\Models\RobotOrderJob;
use App\Services\Internal\Notify\Feishu;
use Carbon\Carbon;
use Illuminate\Console\Command;

class RobotOrderJobsTimeout extends Command
{
    public const TIMEOUT_HOUR_THRESHOLD = 8;
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'robot:order-jobs-timeout';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '检查已拣货的机器人作业却长时间未扫描出库'; // @codingStandardsIgnoreLine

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

        $timeoutJobsCount = RobotOrderJob::query()
            ->where('state', RobotOrderJob::STATE_SORTED)
            ->where('updated_at', '<', Carbon::now()->subHours(self::TIMEOUT_HOUR_THRESHOLD))
            ->count();
        if ($timeoutJobsCount > 0) {
            Feishu::sendNotifyText(
                "【机器人作业出库检查】检测到 {$timeoutJobsCount} 个作业已完成拣货，但超过" . self::TIMEOUT_HOUR_THRESHOLD . "小时未扫描出库", // @codingStandardsIgnoreLine
                Feishu::LEVEL_WARN,
                [Feishu::TAG_ROBOT]
            );
        }
    }
}
