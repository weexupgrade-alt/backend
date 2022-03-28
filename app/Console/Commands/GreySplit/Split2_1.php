<?php

namespace App\Console\Commands\GreySplit;

use App\BulkStorageHistory;
use App\BulkWarehouseStorage;
use App\Helper;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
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

        Helper::writeLog(config("others.migrate_log_file"), $start);
        if (!Storage::exists(config('others.migrate_user_file'))){
            dd("没有找到迁移用户列表文件");
        }

        $users = explode("\n",trim(Storage::get(config('others.migrate_user_file'))));

        BulkWarehouseStorage::withoutEvents(function () use ($log, $users) {
            BulkWarehouseStorage::whereNotNull('user_id') // 用户id 不能为空
            ->whereNotIn('user_id',$users)
                ->chunk(1000,function ($items) use($log){

                    DB::beginTransaction();
                    try {
                        foreach ($items as $index => $item){
                            $histories = BulkStorageHistory::where('container_id',$item['id'])->whereNull('released_at')->get();
                            $release = config("others.migrate_time");
                            foreach ($histories as $history){
                                Helper::writeLog($log, json_encode($item,JSON_UNESCAPED_UNICODE));
                                $history->released_at = $release;
                                $history->updated_at = config('others.migrate_time');
                                $history->save();
                            }

                            $item->user_id = null;
                            $item->save();
                            Helper::writeLog($log, json_encode($item,JSON_UNESCAPED_UNICODE));
                            Helper::writeLog(config("others.migrate_log_file"), "准备移除非迁移用户大宗储位 => {$index}");
                            foreach ($item->storageBoxes as $box_index => $box){
                                Helper::writeLog($log, json_encode($box,JSON_UNESCAPED_UNICODE));
                                Helper::writeLog(config("others.migrate_log_file"), "准备移除非迁移用户大宗储位 box => {$box_index}");
                                foreach ($box->items as $item_index => $boxitem){
                                    Helper::writeLog(config("others.migrate_log_file"), "准备移除非迁移用户大宗储位 item => {$item_index}");
                                    Helper::writeLog($log, json_encode($boxitem,JSON_UNESCAPED_UNICODE));
                                    $boxitem->forceDelete();
                                }
                                foreach ($box->boxMap as $map_index => $map){
                                    Helper::writeLog(config("others.migrate_log_file"), "准备移除非迁移用户第 {$map_index} 个 box_map");
                                    Helper::writeLog($log, json_encode($map,JSON_UNESCAPED_UNICODE));
                                    $map->forceDelete();
                                }
                                $box->forceDelete();
                            }

                        }
                        DB::commit();
                    } catch (QueryException $e) {
                        DB::rollback();
                        throw $e; //将exception继续抛出  生产环境可以修改为报错后的操作
                    }
                });
        });

        $end = "-----用户大宗储位移除完毕-----\n";
        echo $end;
        Helper::writeLog(config("others.migrate_log_file"), $end);
    }
}
