<?php

namespace App\Console\Commands\Sys\Robot;

use App\AdminUser;
use App\OutboundOrderPickingBatch;
use App\Models\RobotEventLog;
use App\Models\RobotOrderJob;
use App\Models\RobotPutawayJob;
use App\Services\BackendTask\BTaskRobotTransferPutawayJobCancel;
use App\Services\BackendTask\BTaskRobotWarehouseEntryPutawayJobCancel;
use App\Services\Lock\SimpleRoughLock;
use App\Services\Notify\Feishu;
use App\Services\Notify\NotifyServer;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class AutoCancelRobotJobs extends Command
{
    public const CANCEL_HOUR_THRESHOLD = 9;
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'robot:auto-cancel-jobs';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '检查ACCEPT后长时间未进行下一步的机器人作业,并自动回滚';

    protected $orderJobs;
    protected $putawayJobs;

    /**
     * Create a new command instance.
     *
     * @return void
     */
    public function __construct()
    {
        parent::__construct();
        $this->orderJobs = new Collection();
        $this->putawayJobs = new Collection();
    }

    /**
     * Execute the console command.
     *
     * @return void
     */
    public function handle()
    {
        if (
            SimpleRoughLock::isLockExists(SimpleRoughLock::TYPE_CHARGE_SCHEDULES_BULK_MAKING) ||
            SimpleRoughLock::isLockExists(SimpleRoughLock::TYPE_CHARGE_SCHEDULES_SMALL_MAKING)
        ) {
            // 执行前检查是否在扣费计划中，如果是则不执行
            return;
        }
        $yesterday = Carbon::yesterday()->format('Y-m-d');

        RobotOrderJob::query()
            ->where('created_at', '>', $yesterday)
            ->where('state', RobotOrderJob::STATE_ACCEPT)
            ->chunkById(100, function ($robotOrderJobs) {
                // 重置数据
                $this->orderJobs = new Collection();
                $notifyMessage = '';

                foreach ($robotOrderJobs as $robotOrderJob) {
                    $lastJobLog = RobotEventLog::query()
                        ->where('jobable_id', $robotOrderJob->id)
                        ->where('jobable_type', RobotOrderJob::class)
                        ->orderByDesc('id')->
                        first();

                    if ($robotOrderJob->trashed()) {
                        // 已删除的作业不判断
                        continue;
                    }
                    $diffHours = Carbon::now()->diffInHours(Carbon::parse($lastJobLog->created_at));
                    if ($lastJobLog->event_name == 'ACCEPT' && $diffHours >= self::CANCEL_HOUR_THRESHOLD) {
                        $notifyMessage .= "作业ID：{$lastJobLog->jobable_id},作业类型：{$lastJobLog->jobable_type},过去{$diffHours}小时未开始机器人作业,自动回滚";
                        $notifyMessage .= PHP_EOL;
                        $this->orderJobs->push($robotOrderJob);
                    }
                }

                $this->cancelJob();
                if ($notifyMessage !== '') {
                    app(NotifyServer::class)::sendInfo($notifyMessage, [Feishu::TAG_ROBOT], Feishu::LEVEL_INFO);
                }
            });


        RobotPutawayJob::query()
            ->where('created_at', '>', $yesterday)
            ->where('state', RobotPutawayJob::STATE_ACCEPT)
            ->chunkById(100, function ($robotPutawayJobs) {
                // 重置数据
                $this->putawayJobs = new Collection();
                $notifyMessage = '';

                foreach ($robotPutawayJobs as $robotPutawayJob) {
                    $lastJobLog = RobotEventLog::query()
                        ->where('jobable_id', $robotPutawayJob->id)
                        ->where('jobable_type', RobotPutawayJob::class)
                        ->orderByDesc('id')->
                        first();

                    if ($robotPutawayJob->trashed()) {
                        // 已删除的作业不判断
                        continue;
                    }
                    $diffHours = Carbon::now()->diffInHours(Carbon::parse($lastJobLog->created_at));
                    if ($lastJobLog->event_name == 'ACCEPT' && $diffHours >= self::CANCEL_HOUR_THRESHOLD) {
                        $notifyMessage .= "作业ID：{$lastJobLog->jobable_id},作业类型：{$lastJobLog->jobable_type},过去{$diffHours}小时未开始机器人作业,自动回滚";
                        $notifyMessage .= PHP_EOL;
                        $this->putawayJobs->push($robotPutawayJob);
                    }
                }

                $this->cancelJob();
                if ($notifyMessage !== '') {
                    app(NotifyServer::class)::sendInfo($notifyMessage, [Feishu::TAG_ROBOT], Feishu::LEVEL_INFO);
                }
            });
    }
    public function cancelJob()
    {
        if ($this->orderJobs->isNotEmpty()) {
            OutboundOrderPickingBatch::cancelRobotSort($this->orderJobs);
        }
        if ($this->putawayJobs->isNotEmpty()) {
            DB::transaction(function () {
                foreach ($this->putawayJobs as $job) {
                    $btaskClass = $job->source_type == RobotPutawayJob::SOURCE_TYPE_TRANSFER ?
                     BTaskRobotTransferPutawayJobCancel::class : BTaskRobotWarehouseEntryPutawayJobCancel::class;
                    $eventId = $job->cancelJob();
                    $btask = $btaskClass::makeNew(
                        [$job->id],
                        new AdminUser(),
                        ['eventlogs' => [$job->id => $eventId] ]
                    );
                    $btask->dispatch('robot');
                }
            });
        }
    }
}
