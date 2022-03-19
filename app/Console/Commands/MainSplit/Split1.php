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
    protected $signature = 'splite:1-commodity';

    protected $description = '小包释放迁移用户的储位数据';

    public function handle()
    {
        $start = "-----准备释放迁移用户的小包储位------\n";
        echo $start;
        $log = "splite_main_1_commodity";
        Helper::writeLog($log, $start);

        if (!Storage::exists(config('others.migrate_user_file'))){
            dd("没有找到迁移用户列表文件\n");
        }

        $users = explode("\n",Storage::get(config('others.migrate_user_file')));
        foreach ($users as $user_id){
            echo "开始迁移 $user_id\n";
            Helper::writeLog($log, "开始迁移 $user_id");

            WarehouseStorageRake::whereNotNull('commodity_id')->whereHas('commodity', function (Builder $query) use ($user_id) {
                $query->where('user_id', $user_id);
            })->chunk(1000,function ($rakes) use ($log){
                foreach ($rakes as $rake){
                    Helper::writeLog($log, json_encode($rake,JSON_UNESCAPED_UNICODE));
                    $rake->count = 0;
                    $rake->save();
                }
            });

            WarehouseStorageStack::whereNotNull('commodity_id')->whereHas('commodity', function (Builder $query) use ($user_id) {
                $query->where('user_id', $user_id);
            })->chunk(1000,function ($stacks) use ($log){
                foreach ($stacks as $stack){
                    $stack->count = 0;
                    $stacks->save();
                }
            });
        }

        $end = "-----用户小包储位释放完毕-----\n";
        echo $end;
        Helper::writeLog($log, $end);
    }
}
