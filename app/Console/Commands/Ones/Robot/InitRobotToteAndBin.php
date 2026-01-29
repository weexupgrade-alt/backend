<?php

namespace App\Console\Commands\Ones\Robot;

use App\Models\RobotTote;
use App\Models\RobotToteBin;
use App\Models\RobotToteType;
use App\Warehouse;
use Illuminate\Console\Command;

// @codingStandardsIgnoreStart
class InitRobotToteAndBin extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'ones:init:robot-tote-and-bin
                            {--warehouseIds= : 要初始化的仓库ID，多个用逗号分隔（默认1）}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '机器人初始化料箱和料箱格';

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

        // 初始化料箱类型（保持不变）
        if (RobotToteType::query()->count() == 0) {
            $this->info('开始初始化料箱类型...');
            RobotToteType::create([
                'name' => '单格料箱',
                'outer_length' => 64.77,
                'outer_width' => 46.99,
                'outer_height' => 59.69,
                'bin_count' => 1,
                'inner_length' => 63.5,
                'inner_width' => 45.72,
                'inner_height' => 58.42,
            ]);
            RobotToteType::create([
                'name' => '三格料箱',
                'outer_length' => 45.72,
                'outer_width' => 41.91,
                'outer_height' => 83.82,
                'bin_count' => 3,
                'inner_length' => 43.49,
                'inner_width' => 37.46,
                'inner_height' => 26.03,
            ]);
            RobotToteType::create([
                'name' => '六格料箱',
                'outer_length' => 45.72,
                'outer_width' => 41.91,
                'outer_height' => 83.82,
                'bin_count' => 6,
                'inner_length' => 43.49,
                'inner_width' => 18.54,
                'inner_height' => 26.03,
            ]);
            RobotToteType::create([
                'name' => '九格料箱',
                'outer_length' => 45.72,
                'outer_width' => 41.91,
                'outer_height' => 83.82,
                'bin_count' => 9,
                'inner_length' => 43.49,
                'inner_width' => 12.44,
                'inner_height' => 26.03,
            ]);
            RobotToteType::create([
                'name' => '三十格料箱',
                'outer_length' => 45.72,
                'outer_width' => 41.91,
                'outer_height' => 83.82,
                'bin_count' => 30,
                'inner_length' => 43.49,
                'inner_width' => 12.44,
                'inner_height' => 26.03,
            ]);
            RobotToteType::create([
                'name' => '多单料箱',
                'outer_length' => 45.72,
                'outer_width' => 41.91,
                'outer_height' => 83.82,
                'bin_count' => 45,
                'inner_length' => 43.49,
                'inner_width' => 12.44,
                'inner_height' => 26.03,
            ]);
        }

        // 初始化料箱
        // 料箱类型(格子数) => 初始化数量
        $init_array = [
            'T' => 999, // 标准料箱
            'X1' => 999,
            'X3' => 999,
            'X6' => 999,
            'X9' => 999,
            'W3X' => 999,
            'M1' => 999,
        ];

        // 初始化仓库
        // 进度条
        $this->info('开始初始化仓库...');
        $bar = $this->output->createProgressBar(count($warehouseIds));
        $bar->start();
        foreach ($warehouseIds as $warehouseId) {
            $this->info("开始初始化仓库ID为 {$warehouseId} 的料箱...");

            // 检查仓库ID是否存在
            if (!Warehouse::where('id', $warehouseId)->exists()) {
                $this->error("仓库ID为 {$warehouseId} 的仓库不存在，跳过初始化。");
                continue;
            }

            // 检查是否已经存在该仓库的料箱
            if (RobotTote::where('warehouse_id', $warehouseId)->count() > 0) {
                $this->error("仓库ID为 {$warehouseId} 的料箱已存在，跳过初始化。");
                continue;
            }

            foreach ($init_array as $bin_type => $tote_count) {
                $bin_count_prefix = $bin_type == 'T' ? 1 : substr($bin_type, 1);
                // X 替换为 0
                $bin_count = str_replace('X', '0', $bin_count_prefix);
                if($bin_type == 'M1'){
                    $bin_count_prefix = 'M';
                    $bin_count = '45';
                }
                // 料格数量是几位数，方便补全
                $binCountLen = strlen($bin_count);
                $type = RobotToteType::where('bin_count', $bin_count)->first();
                for ($i = 1; $i <= $tote_count; $i++) {
                    $tote_serial = str_pad((string)$i, 3, '0', STR_PAD_LEFT);
                    $tote_sn = $bin_type . $tote_serial ;
                    $tote = RobotTote::create([
                        'tote_sn' => $tote_sn,
                        'type_id' => $type->id,
                        'warehouse_id' => $warehouseId, // 参数位置保持不变
                        'active' => true,
                        'occupied' => false,
                    ]);
                    for ($j = 1; $j <= $bin_count; $j++) {
                        $label_sn = 'P' . $bin_count_prefix . $tote_serial . str_pad((string)$j, $binCountLen, '0', STR_PAD_LEFT);
                        RobotToteBin::create([
                            'tote_id' => $tote->id,
                            'type_id' => $type->id,
                            'warehouse_id' => $warehouseId, // 参数位置保持不变
                            'label_sn' => $bin_count == 1 ? $tote_sn : $label_sn,
                            'color' => 'Red',
                            'occupied' => false,
                            'inner_length' => $type->inner_length,
                            'inner_width' => $type->inner_width,
                            'inner_height' => $type->inner_height,
                        ]);
                    }
                }
            }
            $this->info("仓库ID为 {$warehouseId} 的料箱初始化完成。");
            $bar->advance();
        }
        $bar->finish();
    }
}
// @codingStandardsIgnoreEnd
