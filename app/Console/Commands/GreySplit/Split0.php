<?php

namespace App\Console\Commands\GreySplit;

use App\BatchOutboundOrder;
use App\Helper;
use Illuminate\Console\Command;

/**
 * 第0步，确保当前没有要跨用户的数据
 */
class Split0 extends Command
{
    protected $signature = 'splite:0-check';

    protected $description = '检查当前没有要跨用户的数据';

    public function handle()
    {
        $start = "-----准备检查有无分拣中订单------\n";
        echo $start;

        $log = "splite_0_check";
        Helper::writeLog($log, $start);

        $batch = BatchOutboundOrder::where('state', BatchOutboundOrder::STATE_SORTING)->get();

        if (count($batch) > 0){
            var_dump($batch->toArray());
            dd("有分拣中订单，请退出");
        }
    }
}
