<?php

namespace App\Console\Commands\Ones\Release\OutboundOrderPickngBatch;

use App\OutboundOrderPickingBatch;
use Illuminate\Console\Command;

// @codingStandardsIgnoreStart
class InitPickingBatchLayer extends Command
{
    protected $signature = 'ones:release:outbound-order-pickng-batch:init-picking-batch-layer {--warehouseId=1} {--save=0}';

    protected $description = '发布脚本，初始化拣货批次对应储位层级关系';

    public function handle()
    {
        $this->info('开始进行处理');
        $save = boolval($this->option('save'));
        $warehouseId = $this->option('warehouseId');

        // 只处理对应仓库的拣货批次
        $query = OutboundOrderPickingBatch::query()
            ->where('warehouse_id', $warehouseId)
            ->where('state', OutboundOrderPickingBatch::STATE_SORTING);

        $count = $query->count();
        $this->info("共有{$count}条数据");
        $bar = $this->output->createProgressBar($count);

        $query->chunkById(1000, function ($items) use ($save, &$bar) {
            foreach ($items as $item) {
                $bar->advance();

                $layer = [];
                $item->orders->each(function ($orders) use (&$layer) {
                    $orders->each(function ($order) use (&$layer) {
                        $order->backlogs->each(function ($backlog) use (&$layer) {
                            $layer[] = $backlog->container->layer;
                        });
                    });

                    $layer = array_unique($layer);
                });

                $item->layer = $layer;
                if ($save && $item->isDirty()) {
                    $item->save();
                }
            }
        });

        $bar->finish();
        echo PHP_EOL;
        $this->info('处理完成');
    }
}
// @codingStandardsIgnoreEnd
