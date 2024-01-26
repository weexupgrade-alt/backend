<?php

namespace App\Console\Commands\Sys\Robot;

use App\Helper;
use App\Models\RobotEventLog;
use App\Models\RobotPutawayJob;
use App\Services\Notify\Feishu;
use App\Services\Notify\NotifyServer;
use Carbon\Carbon;
use Illuminate\Console\Command;

class RetryFailedRobotPutawayJobs extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'robot:retry-failed-robot-putawayjobs';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '重试扣费期间失败的机器人上架任务';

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
        // 正常来说只检查扣费期间失败的任务
        $startTime = Carbon::today();
        $query = RobotPutawayJob::query()
                ->where('created_at', '>=', $startTime)
                ->whereIn('state', [RobotPutawayJob::STATE_FAILED,RobotPutawayJob::STATE_UNCHARGED]);

        foreach ($query->cursor() as $job) {
            if (!str_contains($job->error_message, '系统正在对该功能进行锁定中，请稍后再试。')) {
                // 不是扣费锁的异常，跳过
                continue;
            }
            $eventQuery = RobotEventLog::where('jobable_id', $job->id)->where('event_name', 'PUTINDUCT');
            if (!$eventQuery->exists()) {
                // LOCUS 未回传完成事件，跳过
                continue;
            }
            Helper::writeLog('robot_retry', 'retry_job:' . json_encode($job->toArray()));
            try {
                $job->completeJob();
            } catch (\Throwable $th) {
                $message = $th->getMessage() . PHP_EOL . $th->getTraceAsString();
                Helper::writeLog('robot_retry', 'retry_fail:'  . $message);
                NotifyServer::sendError('重试机器人上架任务失败:' . $message, [Feishu::TAG_ROBOT], Feishu::LEVEL_ERROR);
            }
        }
    }
}
