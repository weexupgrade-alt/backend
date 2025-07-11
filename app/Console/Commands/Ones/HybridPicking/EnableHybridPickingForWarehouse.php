<?php

namespace App\Console\Commands\Ones\HybridPicking;

use App\Warehouse;
use Illuminate\Console\Command;

class EnableHybridPickingForWarehouse extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    // @codingStandardsIgnoreStart
    protected $signature = 'ones:enable:hybrid-picking-for-warehouse
                            {--warehouseIds= : 要开启的仓库ID，多个用逗号分隔（默认1）}';
    // @codingStandardsIgnoreEnd

    /**
     * The console command description.
     *
     * @var string
     */
    // @codingStandardsIgnoreLine
    protected $description = '为仓库开启「hybrid/混合拣货」业务';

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
        // 获取仓库ID参数，用逗号分隔
        $warehouseIds = explode(',', $this->option('warehouseIds') ?? '1');

        // 开启混合拣货服务
        // 进度条
        // @codingStandardsIgnoreStart
        $this->info('开始开启混合拣货服务...');
        $bar = $this->output->createProgressBar(count($warehouseIds));
        $bar->start();
        foreach ($warehouseIds as $warehouseId) {
            $this->info("开始开启仓库ID为 {$warehouseId} 的混合拣货服务...");

            // 检查仓库ID是否存在
            if (!$warehouse = Warehouse::query()->find($warehouseId)) {
                $this->error("仓库ID为 {$warehouseId} 的仓库不存在，跳过开启。");
                continue;
            }

            // 检查是否已经开启混合拣货服务
            /** @var Warehouse $warehouse */
            if ($warehouse->has_hybrid_picking) {
                $this->error("仓库ID为 {$warehouseId} 的混合拣货服务已开启，跳过开启。");
                continue;
            }

            // 开启混合拣货服务
            $warehouse->has_hybrid_picking = true;
            $warehouse->save();
            $this->info("仓库ID为 {$warehouseId} 的混合拣货服务开启完成。");
            $bar->advance();
        }
        $bar->finish();
        // @codingStandardsIgnoreEnd
    }
}
