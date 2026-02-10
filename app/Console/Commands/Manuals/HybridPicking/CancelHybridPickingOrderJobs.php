<?php

namespace App\Console\Commands\Manuals\HybridPicking;

use App\Models\HybridPickingOrderJob;
use App\Models\HybridPickingOrderJobEventLog;
use App\OutboundOrderPickingBatch;
use App\Services\Global\SysLock\SimpleRoughLock;
use App\Services\Internal\Notify\Feishu;
use App\Services\Business\Notify\NotifyServer;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection;

class CancelHybridPickingOrderJobs extends Command
{
    public const CANCEL_HOUR_THRESHOLD = 9;
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'manuals:hybrid-picking:cancel-order-jobs';

    /**
     * The console command description.
     *
     * @var string
     */
    // @codingStandardsIgnoreLine
    protected $description = '取消未开始处理的混合拣货作业';

    protected $orderJobs;

    /**
     * Create a new command instance.
     *
     * @return void
     */
    public function __construct()
    {
        parent::__construct();
        $this->orderJobs = new Collection();
    }

    /**
     * Execute the console command.
     *
     * @return void
     */
    public function handle()
    {
        if (
            SimpleRoughLock::isLockExists(SimpleRoughLock::TYPE_CHARGE_SCHEDULES_SMALL_MAKING)
        ) {
            // 执行前检查是否在扣费计划中，如果是则不执行
            return;
        }

        HybridPickingOrderJob::query()
            ->where('state', HybridPickingOrderJob::STATE_WAITING_FOR_PICKING)
            ->chunkById(100, function ($hybridPickingOrderJobs) {
                // 重置数据
                $this->orderJobs = new Collection();
                $notifyMessage = '';

                foreach ($hybridPickingOrderJobs as $hybridPickingOrderJob) {
                    $lastJobLog = HybridPickingOrderJobEventLog::query()
                        ->where('jobable_id', $hybridPickingOrderJob->id)
                        ->where('jobable_type', HybridPickingOrderJob::class)
                        ->orderByDesc('id')->
                        first();

                    if ($hybridPickingOrderJob->trashed()) {
                        // 已删除的作业不判断
                        continue;
                    }
                    $diffHours = Carbon::now()->diffInHours(Carbon::parse($lastJobLog->created_at));
                    if ($lastJobLog->event_name == 'NEW' && $diffHours >= self::CANCEL_HOUR_THRESHOLD) {
                        $notifyMessage .= "作业ID：{$lastJobLog->jobable_id},作业类型：{$lastJobLog->jobable_type},过去{$diffHours}小时未开始混合家伙作业,进行回滚";
                        $notifyMessage .= PHP_EOL;
                        $this->orderJobs->push($hybridPickingOrderJob);
                    }
                }

                $this->cancelJob();
                if ($notifyMessage !== '') {
                    NotifyServer::sendInfo($notifyMessage, [Feishu::TAG_HYBRID_PICKING], Feishu::LEVEL_INFO);
                }
            });
    }
    public function cancelJob()
    {
        OutboundOrderPickingBatch::cancelHybridPicking($this->orderJobs);
    }
}
