<?php

namespace App\Console\Commands\Charge20_Init;

use App\BulkStorageBoxItem;
use App\ModelLog;
use Illuminate\Console\Command;

class RecoverBulkPutOnAtCommand extends Command
{
    protected $signature = 'recover:bulk-put-on-at {--before="2022-11-26 12:03:18"} {--user_id=""}';

    protected $description = '大宗上架时间还原';

    public function handle()
    {
        $logfile = "recover-putonat";

        $before = $this->option("before");

        // 找到所有的小传大的上架记录
        ModelLog::where("created_at", "<=", $before)
            ->where('change_method', 'change-to-bulk-commodity')
            ->where('created_at', '>=', "2021-08-16 00:00:00")
            ->chunk(1000,function ($items) use($before,$logfile){
                foreach ($items as $log){

                    $warehouseId = $log->warehouse_id;
                    $bulkCommodityId = $log->logable_id;

                    $fromTime = date("Y-m-d H:i:s", strtotime($log->created_at) - 1);
                    $toTime = date("Y-m-d H:i:s", strtotime($log->created_at) + 1);


                    // 尝试找到这条这条记录的对应的上架批次
                    $batchs = BulkStorageBoxItem::where('commodity_id', $bulkCommodityId)
                        ->where("created_at", ">=", $fromTime)
                        ->where("created_at", "<=", $toTime)
                        ->withTrashed()
                        ->get();

                    if (count($batchs) == 0){ //如果找不到，可能是对应的批次删除了，跳过
                        \App\Helper::writeLog($logfile, "找不到大宗对应的上架批次");
                        \App\Helper::writeLog($logfile, $log);
                        continue;
                    }
                    if (count($batchs) > 1){
                        \App\Helper::writeLog($logfile, "找到多个上架批次");
                    }
                    \App\Helper::writeLog($logfile, $batchs);
                    $batch = $batchs[0];

                    //根据上架记录追溯小包上架时间
                    $result = Helper::retrospect($log->meta['from_commmodity_id'], $log->warehouse_id, $log->created_at);

                    if (count($result) == 0 ){
                        \App\Helper::writeLog($logfile, "追溯不到小包上架记录 {$log->meta['from_commmodity_id']}, {$log->warehouse_id}, $log->created_at");
                    }else{
                        \App\Helper::writeLog($logfile, "追溯到小包上架记录，按照先进先出原则，取第一条");
                        \App\Helper::writeLog($logfile, $result);

                        \App\Helper::writeLog($logfile, "批次".$batch->id."的上架时间追溯为".$result[0]['put_on_at']);
                    }
                }
            });
    }
}
