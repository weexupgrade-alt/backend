<?php

namespace App\Console\Commands\Sys\Robot;

use App\Helper;
use App\Models\RobotEventLog;
use App\Models\RobotPutawayJob;
use App\Services\Notify\Feishu;
use App\Services\Notify\NotifyServer;
use Carbon\Carbon;
use Illuminate\Console\Command;

class CheckTimeoutJobs extends Command
{
    public const DIFF_HOUR_THRESHOLD = 12;
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'robot:check-timeout-jobs';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '检查长时间未收到回调的机器人作业';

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
        //根据配置切换到主从DB，读自动到从库，写自动到主库
        Helper::switchReadDatabase(true);

        $today = Carbon::today()->format('Y-m-d');
        $yesterday = Carbon::yesterday()->format('Y-m-d');
        $logs = RobotEventLog::whereBetween('created_at', [$yesterday,$today])
                    ->select('jobable_id')
                    ->groupBy('jobable_id')
                    ->get();

        $notifyMessage = '';
        foreach ($logs as $log) {
            $lastJobLog = RobotEventLog::where('jobable_id', $log->jobable_id)->orderByDesc('created_at')->first();
            $job = $lastJobLog->getJob();
            if (!$job || $job->trashed()) {
                // 已删除的作业不判断
                continue;
            }
            $diffHours = Carbon::now()->diffInHours(Carbon::parse($lastJobLog->created_at));
            if (!$this->inCompleteAction($lastJobLog->event_name) && $diffHours >= self::DIFF_HOUR_THRESHOLD) {
                $notifyMessage .= "作业ID：{$lastJobLog->jobable_id},作业类型：{$lastJobLog->jobable_type},最后事件：{$lastJobLog->event_name},过去{$diffHours}小时未收到回调的机器人作业";
                $notifyMessage .= PHP_EOL;
            }
        }
        $level = Feishu::LEVEL_ERROR;
        if (empty($notifyMessage)) {
            $notifyMessage = '脚本未检测到长时间未收到回调的机器人作业';
            $level = Feishu::LEVEL_INFO;
        }
        app(NotifyServer::class)::sendInfo($notifyMessage, [Feishu::TAG_ROBOT], $level);
    }

    protected function inCompleteAction($action): bool
    {
        $completeActions = [
            'REJECT'         ,   // 任务被拒绝
            'CANCELCOMPLETE' ,   // 取消完成
            'PUTCOMPLETE'    ,   // putawayJob 完成
            'PICKCOMPLETE'   ,   // orderJob 完成
        ];
        return in_array($action, $completeActions);
    }
}
