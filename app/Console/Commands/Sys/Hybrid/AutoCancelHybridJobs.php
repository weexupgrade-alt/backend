<?php

namespace App\Console\Commands\Sys\Hybrid;

use App\Models\HybridPickingOrderJob;
use App\OutboundOrderPickingBatch;
use App\Services\Business\Notify\NotifyServer;
use App\Services\Global\SysLock\SimpleRoughLock;
use App\Services\Internal\Notify\Feishu;
use Carbon\Carbon;
use App\Helper;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection;

class AutoCancelHybridJobs extends Command
{
    public const CANCEL_HOUR_THRESHOLD = 48;
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'hybrid:auto-cancel-jobs';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '检查未完成的混合拣货作业，自动回滚'; // @codingStandardsIgnoreLine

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
        $timepoint = Carbon::now()->subHours(self::CANCEL_HOUR_THRESHOLD)->format('Y-m-d');
        HybridPickingOrderJob::query()
            ->where('created_at', '>', $timepoint)
            ->whereIn('state', [
                HybridPickingOrderJob::STATE_WAITING_FOR_PICKING,
                HybridPickingOrderJob::STATE_PROCESSING
            ])
            ->chunkById(100, function ($orderJobs) {
                // 重置数据
                $this->orderJobs = new Collection();
                $notifyMessage = '';
                foreach ($orderJobs as $orderJob) {
                    if ($orderJob->trashed()) {
                        // 已删除的作业不判断
                        continue;
                    }
                    $diffHours = Carbon::now()->diffInHours(Carbon::parse($orderJob->created_at));
                    if ($diffHours >= self::CANCEL_HOUR_THRESHOLD) {
                        $notifyMessage .= "混合拣货作业ID：{$orderJob->id},过去{$diffHours}小时未完成,已自动回滚";
                        $notifyMessage .= PHP_EOL;
                        $this->orderJobs->push($orderJob);
                    }
                }

                $this->cancelJob();
                if ($notifyMessage !== '') {
                    NotifyServer::sendInfo($notifyMessage, [Feishu::TAG_ROBOT], Feishu::LEVEL_INFO);
                    Helper::writeLog('temp', $notifyMessage);
                    $this->info($notifyMessage);
                }
            });
    }
    public function cancelJob()
    {
        if ($this->orderJobs->isNotEmpty()) {
            OutboundOrderPickingBatch::cancelHybridPicking($this->orderJobs);
        }
    }
}
