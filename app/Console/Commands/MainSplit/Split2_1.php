<?php

namespace App\Console\Commands\MainSplit;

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
        $log = 'splite_main_2_1_bulk-release';
        Helper::writeLog($log, $start);

        if (!Storage::exists(config('others.migrate_user_file'))){
            dd("没有找到迁移用户列表文件\n");
        }

        $users = explode("\n",Storage::get(config('others.migrate_user_file')));
        foreach ($users as $user_id){
            echo "开始移除 $user_id\n";
            Helper::writeLog($log, "开始移除 $user_id");
            BulkWarehouseStorage::whereUserId($user_id)->chunk(1000,function ($storages) use ($log){
                foreach ($storages as $storage){
                    Helper::writeLog($log, json_encode($storage, JSON_UNESCAPED_UNICODE));
                    $storage->user_id = null;
                    $storage->save();

                    // 储位关联的 box / item (软)删除
                    foreach ($storage->storageBoxes as $box){
                        Helper::writeLog($log, json_encode($box,JSON_UNESCAPED_UNICODE));
                        foreach ($box->items as $boxitem){
                            Helper::writeLog($log, json_encode($boxitem,JSON_UNESCAPED_UNICODE));
                            $boxitem->delete();
                        }
                        $box->deleted();
                    }
                }
            });

        }

        $end = "-----用户大宗储位移除完毕-----\n";
        echo $end;
        Helper::writeLog(config('others.split_log_name'), $end);
    }
}
