<?php

namespace App\Console\Commands\GreySplit;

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

        $log = "splite_1_commodity";
        Helper::writeLog($log, $start);

        if (!Storage::exists(config('others.migrate_user_file'))){
            dd("没有找到迁移用户列表文件");
        }

        $users = explode("\n",Storage::get(config('others.migrate_user_file')));

        Helper::writeLog($log, "准备移除非迁移用户小包流通区库存");
        WarehouseStorageRake::whereNotNull('commodity_id')->with(['commodity' =>  function ($query) use ($users) {
            $query->whereNotIn('user_id',$users);
        }])->chunk(1000,function ($items) use ($log){
            foreach ($items as $item){
                Helper::writeLog($log, json_encode($item->toArray(),JSON_UNESCAPED_UNICODE));
                $item->commodity_id = null;
                $item->count = 0;
                $item->save();
            }
        });

        Helper::writeLog($log, "准备移除非迁移用户密集区库存");
        WarehouseStorageStack::whereNotNull('commodity_id')->with(['commodity' =>  function ($query) use ($users) {
            $query->whereNotIn('user_id',$users);
        }])->chunk(1000,function ($items) use ($log){
            foreach ($items as $item){
                Helper::writeLog($log, json_encode($item->toArray(),JSON_UNESCAPED_UNICODE));
                $item->commodity_id = null;
                $item->count = 0;
                $item->save();
            }
        });

        $end = "-----用户小包储位释放完毕-----\n";
        echo $end;
        Helper::writeLog($log, $end);
    }
}
