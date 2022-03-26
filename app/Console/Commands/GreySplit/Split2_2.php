<?php

namespace App\Console\Commands\GreySplit;

use App\BulkCommodityWarehouse;
use App\BulkStorageHistory;
use App\BulkWarehouseStorage;
use App\Helper;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Storage;

class Split2_2 extends Command
{
    protected $signature = 'splite:2-2-bulk-history-release';

    protected $description = '将大宗储位占用历史中，这几个用户当前正在占用的，填写释放时间是当前';

    public function handle()
    {
        $start = "-----释放大宗占用历史------\n";
        echo $start;

        $log = "splite_2_2_bulk-history_release";

        Helper::writeLog($log, $start);

        $release = config("others.migrate_time");

        if (!Storage::exists(config('others.migrate_user_file'))){
            dd("没有找到迁移用户列表文件");
        }

        $users = explode("\n",trim(Storage::get(config('others.migrate_user_file'))));

//        BulkStorageHistory::withoutEvents(function () use ($log, $release, $users) {
//            BulkStorageHistory::whereNotNull('user_id')->whereNotIn('user_id',$users)
//                ->whereNull('released_at')->chunk(1000,function ($items) use ($release,$log){
//                    foreach ($items as $item){
//                        Helper::writeLog($log, json_encode($item,JSON_UNESCAPED_UNICODE));
//                        $item->released_at = $release;
//                        $item->updated_at = config('others.migrate_time');
//                        $item->save();
//                    }
//                });
//        });


        BulkCommodityWarehouse::withoutEvents(function () use ($log, $users) {
            BulkCommodityWarehouse::whereNotNull("commodity_id")->whereHas('commodity', function (Builder $query) use ($user_id) {
                $query->whereNotIn('user_id', $user_id);
            })->chunk(1000,function ($items) use ($log) {
                foreach ($items as $item){
                    Helper::writeLog($log, json_encode($item,JSON_UNESCAPED_UNICODE));
                    $item->storage_count = 0;
                    $item->save();
                }
            });
        });

        $end = "-----用户大宗占用历史释放完毕-----\n";
        echo $end;
        Helper::writeLog($log, $end);
    }
}
