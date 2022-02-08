<?php

namespace App\Console\Commands\Charge20_Recover;

use App\BulkStorageBoxItem;
use App\ModelLog;
use Illuminate\Console\Command;

class RecoverBulkPutOnAtCommand extends Command
{
    protected $signature = 'recover:bulk-put-on-at {--before="2022-11-26 12:03:18"}';

    protected $description = '大宗上架时间还原';

    public function handle()
    {
        $logfile = "recover-putonat";

        $before = $this->option("before");
        //1，遍历所有的大宗上架记录
        BulkStorageBoxItem::where('created_at', '<=', $before)->chunk(1000,function ($items) use($before,$logfile){
            foreach ($items as $item){
                $box = $item->box;
                if (!$box){
                    continue;
                }
                //如果是从小包转过来的
                if (strpos($box->tracking_no, "from_commodity") !== false){

                    \App\Helper::writeLog($logfile, "当前上架批次是由小转大，准备查找");
                    \App\Helper::writeLog($logfile, $item);

                    //查找在同一时间有没有一条小转大的记录，因为写入时间可能不在同一秒，前后多留一秒
                    $fromTime = date("Y-m-d H:i:s", strtotime($box->created_at) - 1);
                    $toTime = date("Y-m-d H:i:s", strtotime($box->created_at) + 1);
                    $logs = ModelLog::where('logable_id', $item->commodity_id)
                        ->where("created_at", ">=", $fromTime)
                        ->where("created_at", "<=", $toTime)->get();

                    if (count($logs) == 0){
                        \App\Helper::writeLog($logfile, "找不到对应的小包上架记录");
                        \App\Helper::writeLog($logfile, $item);
                        continue;
                    }
                    if (count($logs) > 1){
                        \App\Helper::writeLog($logfile, "找到多条记录,取第一条");
                        \App\Helper::writeLog($logfile, $logs);
                    }
                    $log = $logs[0];
                    \App\Helper::writeLog($logfile, "找到对应的小转大记录，即将开始追溯");
                    \App\Helper::writeLog($logfile, $log);

                    $result = Helper::retrospect($log->meta['from_commmodity_id'], $log->warehouse_id, $before);

                    if (count($result) == 0 ){
                        \App\Helper::writeLog($logfile, "追溯不到小包上架记录 {$log->meta['from_commmodity_id']}, {$log->warehouse_id}, {$before}");
                    }else{
                        \App\Helper::writeLog($logfile, "追溯到小包上架记录，按照先进先出原则，取第一条");
                        \App\Helper::writeLog($logfile, $result);
                    }
                }
            }
        });


        //2，找到上架记录里面，是从小包来的
    }
}
