<?php

namespace App\Console\Commands\Ones\Robot;

use App\Models\RobotTote;
use App\Models\RobotToteBin;
use App\Models\RobotToteType;
use Illuminate\Console\Command;

class InitRobotToteAndBin extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'ones:init:robot-tote-and-bin';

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
        // 初始化料箱类型
        if (RobotToteType::count() == 0) {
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
        }
        // 初始化仓库
        $warhouse_id = 1;
        // 初始化料箱
        // 料箱类型(格子数) => 初始化数量
        $init_array = [
            'T' => 999, // 标准料箱
            'X1' => 999,
            'X3' => 999,
            'X6' => 999,
            'X9' => 999,
        ];
        foreach ($init_array as $bin_type => $tote_count) {
            $bin_count = $bin_type == 'T' ? 1 : substr($bin_type, 1);
            $type = RobotToteType::where('bin_count', $bin_count)->first();
            for ($i = 1; $i <= $tote_count; $i++) {
                $tote_serial = str_pad((string)$i, 3, '0', STR_PAD_LEFT);
                $tote_sn = $bin_type . $tote_serial ;
                $tote = RobotTote::create([
                    'tote_sn' => $tote_sn,
                    'type_id' => $type->id,
                    'warehouse_id' => $warhouse_id,
                    'active' => true,
                    'occupied' => false,
                ]);
                for ($j = 1; $j <= $bin_count; $j++) {
                    $label_sn = 'P' . $bin_count . $tote_serial . $j;
                    RobotToteBin::create([
                        'tote_id' => $tote->id,
                        'type_id' => $type->id,
                        'warehouse_id' => $warhouse_id,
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
    }
}
