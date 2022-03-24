<?php

namespace App\Console\Commands\MainSplit;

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
    protected $signature = 'splite:2-2-bulk-history-release {--user_id=0}';

    protected $description = '将大宗储位占用历史中，这几个用户当前正在占用的，填写释放时间是当前';

    public function handle()
    {
        $user_id = $this->option("user_id");
        if ($user_id == 0){
            dd("请传入用户id");
        }

        $start = "-----释放{$user_id}大宗占用历史------\n";
        echo $start;
        $log = 'splite_main_2_2_bulk_history_release';
        Helper::writeLog(config("others.migrate_log_file"), $start);

        echo "开始释放 $user_id\n";
        Helper::writeLog(config("others.migrate_log_file"), "开始释放 $user_id");

        $release = config("others.migrate_time");

        BulkWarehouseStorage::withoutEvents(function () use ($log, $release, $user_id) {
            BulkStorageHistory::whereUserId($user_id)->whereNull('released_at')->chunk(1000,function ($histories) use ($release, $log){
                foreach ($histories as $history){
                    Helper::writeLog($log, json_encode($history,JSON_UNESCAPED_UNICODE));
                    $history->released_at = $release;
                    $history->save();
                }
            });
        });

//        Reservation::with('reservable')->with

        // 名义库存置为 0
        BulkCommodityWarehouse::withoutEvents(function () use ($log, $user_id) {
            BulkCommodityWarehouse::whereNotNull("commodity_id")->whereHas('commodity', function (Builder $query) use ($user_id) {
                $query->where('user_id', $user_id);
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
        Helper::writeLog(config("others.migrate_log_file"), $end);
    }
}
