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
        $start = "-----准备移除非迁移用户的大宗储位------\n";
        echo $start;
        $log = "splite_2_1_bulk_release";

        Helper::writeLog($log, $start);
        if (!Storage::exists(config('others.migrate_user_file'))){
            dd("没有找到迁移用户列表文件");
        }

        $users = explode("\n",Storage::get(config('others.migrate_user_file')));

        BulkWarehouseStorage::whereNotNull('user_id') // 用户id 不能为空
            ->whereNotIn('user_id',$users)
            ->chunk(1000,function ($items) use($log){
            foreach ($items as $item){
                $item->user_id = null;
                $item->save();
                Helper::writeLog($log, json_encode($item,JSON_UNESCAPED_UNICODE));
                foreach ($item->storageBoxes as $box){
                    Helper::writeLog($log, json_encode($box,JSON_UNESCAPED_UNICODE));
                    foreach ($box->items as $boxitem){
                        Helper::writeLog($log, json_encode($boxitem,JSON_UNESCAPED_UNICODE));
                        $boxitem->delete();
                    }
                    $box->deleted();
                }
            }
        });

        $end = "-----用户大宗储位移除完毕-----\n";
        echo $end;
        Helper::writeLog(config('others.split_log_name'), $end);
    }
}
