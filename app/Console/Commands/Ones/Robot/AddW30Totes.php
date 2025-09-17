<?php

namespace App\Console\Commands\Ones\Robot;

use App\Models\RobotTote;
use App\Warehouse;
use Illuminate\Console\Command;

// @codingStandardsIgnoreStart
class AddW30Totes extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'ones:hybrid-picking:add-w30-totes
                            {--warehouseIds= : 要添加的仓库ID，多个用逗号分隔（默认1）}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '混合拣货添加指定类型的料箱';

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
        // 请输入料箱名称
        $toteName = $this->ask('请输入料箱名称');

        // 请输入料箱数量
        $toteCount = $this->ask('请输入料箱数量');

        // 请输入料箱前缀
        $totePrefix = $this->ask('请输入料箱前缀');

        // 请输入料格前缀
        $toteBinPrefix = $this->ask('请输入料格前缀');

        // 请输入料格数量
        $toteBinCount = $this->ask('请输入料格数量');

        // 获取仓库ID参数，用逗号分隔
        $warehouseIds = explode(',', $this->option('warehouseIds') ?? '1');

        $this->info('开始初始化仓库...');
        $bar = $this->output->createProgressBar(count($warehouseIds));
        $bar->start();

        // 创建料箱类型
        \App\Models\RobotToteType::firstOrCreate([
            'name' => $toteName,
            'outer_length' => 45.72,
            'outer_width' => 41.91,
            'outer_height' => 83.82,
            'bin_count' => $toteBinCount,
            'inner_length' => 43.49,
            'inner_width' => 12.44,
            'inner_height' => 26.03,
        ]);
        $type = \App\Models\RobotToteType::query()->where('name', $toteName)->first();

        foreach ($warehouseIds as $warehouseId) {
            $this->info("开始初始化仓库ID为 {$warehouseId} 的料箱...");

            // 检查仓库ID是否存在
            if (!Warehouse::where('id', $warehouseId)->exists()) {
                $this->error("仓库ID为 {$warehouseId} 的仓库不存在，跳过初始化。");
                continue;
            }

            // 检查是否已经存在该仓库的料箱
            if (RobotTote::where('warehouse_id', $warehouseId)->where('type_id', $type->id)->count() > 0) {
                $this->error("仓库ID为 {$warehouseId} 的 {$totePrefix} 料箱已存在，跳过初始化。");
                continue;
            }

            for ($i = 1; $i <= $toteCount; $i++) {
                $tote_serial = str_pad((string)$i, 3, '0', STR_PAD_LEFT);
                $tote_sn = $totePrefix . $tote_serial ;
                $tote = \App\Models\RobotTote::create([
                    'tote_sn' => $tote_sn,
                    'type_id' => $type->id,
                    'warehouse_id' => $warehouseId,
                    'active' => true,
                    'occupied' => false,
                ]);
                for ($j = 1; $j <= $type->bin_count; $j++) {
                    $label_sn = $toteBinPrefix . $tote_serial . str_pad((string)$j, 2, '0', STR_PAD_LEFT);
                    \App\Models\RobotToteBin::create([
                        'tote_id' => $tote->id,
                        'type_id' => $type->id,
                        'warehouse_id' => $warehouseId,
                        'label_sn' => $label_sn,
                        'color' => 'Red',
                        'occupied' => false,
                        'inner_length' => $type->inner_length,
                        'inner_width' => $type->inner_width,
                        'inner_height' => $type->inner_height,
                    ]);
                }
            }

            $this->info("仓库ID为 {$warehouseId} 的料箱初始化完成。");
            $bar->advance();
        }
        $bar->finish();
        $this->info("{$totePrefix} 料箱初始化完成。");
    }
}
// @codingStandardsIgnoreEnd
