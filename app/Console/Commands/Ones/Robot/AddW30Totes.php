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
                            {--warehouseIds= : 要添加的仓库ID，多个用逗号分隔（默认1）} {--toteCount=999 : 要添加的料箱数量}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '混合拣货添加三十格料箱';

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
        $toteCount = $this->option('toteCount');

        $this->info('开始初始化仓库...');
        $bar = $this->output->createProgressBar(count($warehouseIds));
        $bar->start();

        // 创建料箱类型
        \App\Models\RobotToteType::firstOrCreate([
            'name' => '三十格料箱',
            'outer_length' => 45.72,
            'outer_width' => 41.91,
            'outer_height' => 83.82,
            'bin_count' => 30,
            'inner_length' => 43.49,
            'inner_width' => 12.44,
            'inner_height' => 26.03,
        ]);
        $type = \App\Models\RobotToteType::query()->where('name', '三十格料箱')->first();

        foreach ($warehouseIds as $warehouseId) {
            $this->info("开始初始化仓库ID为 {$warehouseId} 的料箱...");

            // 检查仓库ID是否存在
            if (!Warehouse::where('id', $warehouseId)->exists()) {
                $this->error("仓库ID为 {$warehouseId} 的仓库不存在，跳过初始化。");
                continue;
            }

            // 检查是否已经存在该仓库的 W30 料箱
            if (RobotTote::where('warehouse_id', $warehouseId)->where('type_id', $type->id)->count() > 0) {
                $this->error("仓库ID为 {$warehouseId} 的 W30 料箱已存在，跳过初始化。");
                continue;
            }

            for ($i = 1; $i <= $toteCount; $i++) { /** @phpstan-ignore-line */
                $tote_serial = str_pad((string)$i, 3, '0', STR_PAD_LEFT);
                $tote_sn = 'W30' . $tote_serial ;
                $tote = \App\Models\RobotTote::create([
                    'tote_sn' => $tote_sn,
                    'type_id' => $type->id,
                    'warehouse_id' => $warehouseId,
                    'active' => true,
                    'occupied' => false,
                ]);
                for ($j = 1; $j <= $type->bin_count; $j++) {
                    $label_sn = 'P' . $type->bin_count . $tote_serial . str_pad((string)$j, 2, '0', STR_PAD_LEFT);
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
        $this->info('W30 料箱初始化完成。');
    }
}
// @codingStandardsIgnoreEnd
