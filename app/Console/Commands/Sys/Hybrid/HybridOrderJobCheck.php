<?php

namespace App\Console\Commands\Sys\Hybrid;

use App\Models\HybridPickingOrderJob;
use App\Warehouse;
use App\Services\HybridPicking\OrderJobService;
use App\Helper;
use App\Services\Internal\Notify\Feishu;
use Illuminate\Console\Command;

class HybridOrderJobCheck extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'sys:hybrid:order-job-check';

    /**
     * The console command description.
     *
     * @var string
     */
    // @codingStandardsIgnoreLine
    protected $description = '检查各个仓库混合拣货队列(redis)中的任务数与数据库是否一致';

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
        $wareHouses = Warehouse::query()->where('has_hybrid_picking', true)->get();
        $toteTypes = config('hybrid_tote.tote_types');
        foreach ($wareHouses as $warehouse) {
            $orderJobService = new OrderJobService();
            /** @var Warehouse $warehouse */
            $orderJobService->setWarehouse($warehouse);
            foreach ($toteTypes as $toteType => $toteInfo) {
                $jobCountByRedisList = $orderJobService->jobCount($toteType);
                $jobCountByDB = HybridPickingOrderJob::query()
                    ->where('warehouse_id', $warehouse->id)
                    ->where('tote_type', $toteType)
                    ->where('state', HybridPickingOrderJob::STATE_WAITING_FOR_PICKING)
                    ->count();
                // @codingStandardsIgnoreLine
                $info = "仓库 {$warehouse->code} 料箱类型:{$toteType} 队列数量:{$jobCountByRedisList} 数据库数量:{$jobCountByDB}";
                Helper::writeLog('hybrid-order-job-check', $info);
                if ($jobCountByDB  != $jobCountByRedisList) {
                    // @codingStandardsIgnoreLine
                    $info = '任务数量不一致，请排查<br>' . $info;
                    Feishu::sendNotifyText($info, Feishu::LEVEL_ERROR);
                }
                $this->info($info);
            }
        }
    }
}
