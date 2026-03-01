<?php

namespace App\Console\Commands\Manuals\HybridPicking;

use App\OutboundOrderPickingBatch;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

class FinishPickingBatch extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'manuals:hybrid-picking:finish-picking-batch';

    /**
     * The console command description.
     *
     * @var string
     */
    // @codingStandardsIgnoreLine
    protected $description = '完成混合拣货作业批次';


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
        // @codingStandardsIgnoreStart
        $this->info("开始处理未自动完成的混合批次");
        $successCount = 0;
        $failCount = 0;
        OutboundOrderPickingBatch::query()->where('sort_with', OutboundOrderPickingBatch::SORT_WITH_HYBRID)
            ->where('state', OutboundOrderPickingBatch::STATE_SORTING)
            ->where('hybrid_completed', true)
            ->chunkById(100, function ($pickingBatches) use (&$successCount, &$failCount) {
                foreach ($pickingBatches as $pickingBatch) {
                    try {
                        DB::transaction(function () use ($pickingBatch) {
                            $this->info("完成混合批次，批次ID：{$pickingBatch->id}");
                            $pickingBatch->runEvent('finish_sort');
                        });
                        $successCount++;
                    } catch (Throwable $e) {
                        $this->error("完成混合批次失败，批次ID：{$pickingBatch->id}，错误信息：{$e->getMessage()}");
                        $failCount++;
                    }
                }
            });

        $this->info("处理完成。成功：{$successCount}，失败：{$failCount}");
    }
}
