<?php

namespace App\Console\Commands\Ones\HybridPicking;

use App\Models\HybridPickingWall;
use App\Models\HybridPickingWallCell;
use App\Warehouse;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

// @codingStandardsIgnoreStart
class AddWalls extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'ones:hybrid-picking:add-walls
                            {--warehouseIds= : 要添加的仓库ID，多个用逗号分隔（默认1）}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '混合拣货添加分拣墙';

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

        // 请输入料箱数量
        $wallCount = $this->ask('请输入分拣墙数量');

        // 获取仓库ID参数，用逗号分隔
        $warehouseIds = explode(',', $this->option('warehouseIds') ?? '1');


        $this->info('开始初始化仓库...');
        $bar = $this->output->createProgressBar(count($warehouseIds));
        $bar->start();
        DB::transaction(function () use ($warehouseIds, $wallCount,  &$bar) {
            // IL1 是9列，IL2是4列
            $colsByWarehouse = [
                1 => 9, 
                2 => 4
            ];
            foreach ($warehouseIds as $warehouseId) {
                
                $this->info("开始初始化仓库ID为 {$warehouseId} 的料箱...");
                $cols = $colsByWarehouse[(int)$warehouseId] ?? 0;
                if ($cols == 0) {
                    $this->error("仓库ID为 {$warehouseId} 的不支持开通分拣墙，请检查");
                    continue;
                }
                $this->info("当前仓库为 5 行 {$cols} 列...");
                // 检查仓库ID是否存在
                if (!Warehouse::where('id', $warehouseId)->exists()) {
                    $this->error("仓库ID为 {$warehouseId} 的仓库不存在，跳过初始化。");
                    continue;
                }



                for ($i = 1; $i <= $wallCount; $i++) {
                    $wallName = 'W' . $i;

                    // 检查是否已经存在该仓库的料箱
                    if (HybridPickingWall::where('warehouse_id', $warehouseId)->where('name', $wallName)->count() > 0) {
                        $this->error("仓库ID为 {$warehouseId} 的 {$wallName} 分拣墙已存在，跳过初始化。");
                        continue;
                    }

                    $wall = HybridPickingWall::create([
                        'name' => $wallName,
                        'warehouse_id' => $warehouseId,
                    ]);

                    foreach (range('A', 'E') as $c) {
                        for ($r = 1; $r <= $cols; $r++) {
                            $cellName = $wallName . '-' . $c . '-' . $r;
                            HybridPickingWallCell::create([
                                'wall_id' => $wall->id,
                                'warehouse_id' => $warehouseId,
                                'name' => $cellName,
                                'current_job_id' => null,
                            ]);
                        }
                    }
                }

                $this->info("仓库ID为 {$warehouseId} 的分拣墙初始化完成。");
                $bar->advance();
            }
        });
        $bar->finish();
        $this->info("所有分拣墙初始化完成。");
    }
}
// @codingStandardsIgnoreEnd
