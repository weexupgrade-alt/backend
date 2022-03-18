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
    protected $signature = 'splite:0-commodity';

    protected $description = '小包释放迁移用户的储位数据';

    public function handle()
    {
        $start = "-----准备释放迁移用户的小包储位------\n";
        echo $start;
        Helper::writeLog(config('others.split_log_name'), $start);

        if (!Storage::exists(config('others.migrate_user_file'))){
            echo "没有找到迁移用户列表文件\n";
            Helper::writeLog(config('others.split_log_name'), "没有找到迁移用户列表文件\n");
            return ;
        }

        $users = explode("\n",Storage::get(config('others.migrate_user_file')));
        WarehouseStorageRake::whereNotNull('commodity_id')->with(['commodity' =>  function ($query) use ($users) {
            $query->whereNotIn('user_id',$users);
        }])->chunk(1000,function ($items){
            foreach ($items as $item){
                $item->user_id = null;
                $item->count = 0;
                $item->save();
            }
        });

        //todo: 验证一下会加载进内存吗？不行就要 chunk
        WarehouseStorageStack::whereNotNull('commodity_id')->with(['commodity' =>  function ($query) use ($users) {
            $query->whereNotIn('user_id',$users);
        }])->update([
            'count' => 0,
            'user_id' => null,
        ]);


        $end = "-----用户小包储位释放完毕-----\n";
        echo $end;
        Helper::writeLog(config('others.split_log_name'), $end);
    }
}
