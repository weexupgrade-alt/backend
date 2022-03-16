<?php

namespace App\Console\Commands\GreySplit;

use App\BulkWarehouseStorage;
use App\Helper;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class Split2_1 extends Command
{
    protected $signature = 'splite:2-1-bulk-release';

    protected $description = '释放迁移用户大宗储位';

    public function handle()
    {
        $start = "-----准备移除迁移用户的大宗储位------\n";
        echo $start;
        Helper::writeLog(config('others.split_log_name'), $start);

        if (!Storage::exists(config('others.migrate_user_file'))){
            echo "没有找到迁移用户列表文件\n";
            Helper::writeLog(config('others.split_log_name'), "没有找到迁移用户列表文件\n");
            return ;
        }

        $users = explode("\n",Storage::get(config('others.migrate_user_file')));
        BulkWarehouseStorage::whereNotIn('user_id',$users)->update(['user_id' => null]);

        $end = "-----用户大宗储位移除完毕-----\n";
        echo $end;
        Helper::writeLog(config('others.split_log_name'), $end);
    }
}
