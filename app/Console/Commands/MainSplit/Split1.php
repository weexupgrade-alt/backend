<?php

namespace App\Console\Commands\MainSplit;

use App\Helper;
use App\WarehouseStorageRake;
use App\WarehouseStorageStack;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Storage;

class Split1 extends Command
{
    protected $signature = 'splite:1-commodity {--user_id=0}';

    protected $description = '小包释放迁移用户的储位数据';

    public function handle()
    {
        $user_id = $this->option("user_id");
        if ($user_id == 0){
            dd("请传入用户id");
        }

        $start = "-----准备释放迁移用户的小包储位{$user_id}------\n";

        $log = "splite_main_1_commodity"; //恢复日志

        Helper::writeLog(config("others.migrate_log_file"), $start);

        Helper::writeLog($log, "开始释放 $user_id");

        WarehouseStorageRake::whereNotNull('commodity_id')->whereHas('commodity', function (Builder $query) use ($user_id) {
            $query->where('user_id', $user_id);
        })->chunk(1000,function ($rakes) use ($user_id, $log){
            foreach ($rakes as $index => $rake){
                Helper::writeLog(config("others.migrate_log_file"), "正在为{$user_id} 释放第{$index} 个流通区数据");
                Helper::writeLog($log, json_encode($rake,JSON_UNESCAPED_UNICODE));
                $rake->count = 0;
                $rake->save();
            }
        });

        WarehouseStorageStack::whereNotNull('commodity_id')->whereHas('commodity', function (Builder $query) use ($user_id) {
            $query->where('user_id', $user_id);
        })->chunk(1000,function ($stacks) use ($user_id, $log){
            foreach ($stacks as $index => $stack){
                Helper::writeLog(config("others.migrate_log_file"), "正在为{$user_id} 释放第{$index} 个密集区数据");
                Helper::writeLog($log, json_encode($stack,JSON_UNESCAPED_UNICODE));
                $stack->count = 0;
                $stack->save();
            }
        });

        $end = "-----用户{$user_id}小包储位释放完毕-----\n";
        echo $end;
        Helper::writeLog(config("others.migrate_log_file"), $end);
    }
}
