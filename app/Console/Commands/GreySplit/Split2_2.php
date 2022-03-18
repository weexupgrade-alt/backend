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
        Helper::writeLog(config('others.split_log_name'), $start);

        $release = "2022-03-26 00:00:00";

        if (!Storage::exists(config('others.migrate_user_file'))){
            echo "没有找到迁移用户列表文件\n";
            Helper::writeLog(config('others.split_log_name'), "没有找到迁移用户列表文件\n");
            return ;
        }
        $users = explode("\n",Storage::get(config('others.migrate_user_file')));

        BulkStorageHistory::whereNotNull('user_id')->whereNotIn('user_id',$users)
            ->whereNull('released_at')->chunk(1000,function ($items) use ($release){
                foreach ($items as $item){
                    $item->released_at = $release;
                    $item->save();
                }
            });


        // 名义库存置为 0
        BulkCommodityWarehouse::whereNotNull("commodity_id")->whereHas('commodity', function (Builder $query) use ($users) {
            $query->whereNotIn('user_id', $users);
        })->update(['storage_count' => 0]);

        $end = "-----用户大宗占用历史释放完毕-----\n";
        echo $end;
        Helper::writeLog(config('others.split_log_name'), $end);
    }
}
