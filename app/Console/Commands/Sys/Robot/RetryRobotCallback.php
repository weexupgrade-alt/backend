<?php

namespace App\Console\Commands\Sys\Robot;

use App\Helper;
use App\Jobs\Robot\OrderJob\RobotOrderJobCallbackJob;
use App\Jobs\Robot\PutawayJob\RobotPutawayJobCallbackJob;
use App\Models\RobotEventLog;
use Illuminate\Console\Command;
use Illuminate\Console\ConfirmableTrait;

class RetryRobotCallback extends Command
{
    use ConfirmableTrait;

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'robot:retry-callback {--robotEventLogId=}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '通过 robotEventLogId 重试某个机器人回调';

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
        // 生产环境时会进行确认询问
        if (! $this->confirmToProceed()) {
            return;
        }

        $robotEventLogId = $this->option('robotEventLogId');
        if (!$robotEventLogId) {
            self::handelMsg('robotEventLogId 必传', 'error');
            return;
        }
        self::handelMsg('重试 - ' . $robotEventLogId);

        /** @var RobotEventLog $robotEventLog */
        $robotEventLog = RobotEventLog::query()
            ->where('id', $robotEventLogId)
            ->where('originator', 'LOCUS')
            ->first();

        if (!$robotEventLog) { /** @phpstan-ignore-line */
            self::handelMsg('未找到对应的回调日志', 'error');
            return;
        }

        if ('orderJob' == $robotEventLog->jobable_type) {
            // 拣货回调
            RobotOrderJobCallbackJob::dispatch([
                'robot_order_job_id' => $robotEventLog->jobable_id,
                'requestData' => $robotEventLog->meta,
                'robotEventLogId' => $robotEventLog->id,
            ])
            ->onQueue('robot');
        } elseif ('putawayJob' == $robotEventLog->jobable_type) {
            // 上架回调
            RobotPutawayJobCallbackJob::dispatch($robotEventLog->meta)->onQueue('robot');
        } else {
            self::handelMsg('作业类型不正确 - ' . $robotEventLog->jobable_type, 'error');
            return;
        }

        self::handelMsg($robotEventLogId . ' - ' . $robotEventLog->jobable_type . ' - 回调重试已触发');
    }

    private function handelMsg(string $msg, string $type = 'info')
    {
        if ('info' == $type) {
            $this->info($msg);
        } else {
            $this->error($msg);
        }

        Helper::WriteLog('retry-robot-callback', $msg);
    }
}
