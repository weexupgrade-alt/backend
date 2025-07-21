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
            ->where('state', OutboundOrderPickingBatch::STATE_SORTING)
            ->with(['orders.backlogs.container']);

        $count = $query->count();
        $this->info("共有{$count}条数据");
        $bar = $this->output->createProgressBar($count);

        $query->chunkById(1000, function ($items) use ($save, &$bar) {
            foreach ($items as $item) {
                $bar->advance();

                $layer = [];
                foreach ($item->orders as $order) {
                    foreach ($order->backlogs as $backlog) {
                        $layer[] = $backlog->container->layer;
                    }
                    $layer = array_values(array_unique($layer));
                }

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
