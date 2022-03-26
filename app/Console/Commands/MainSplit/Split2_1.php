<?php

namespace App\Console\Commands\MainSplit;

use App\BulkStorageHistory;
use App\BulkWarehouseStorage;
use App\Helper;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class Split2_1 extends Command
{
    protected $signature = 'splite:2-1-bulk-release  {--user_id=0}';

    protected $description = '释放迁移用户大宗储位';

    public function handle()
    {
        $user_id = $this->option("user_id");
        if ($user_id == 0){
            dd("请传入用户id");
        }

        $start = "-----准备释放 {$user_id} 的大宗储位------\n";
        echo $start;

        Helper::writeLog(config("others.migrate_log_file"), $start);
        $log = 'splite_main_2_1_bulk-release';

        Helper::writeLog(config("others.migrate_log_file"), "开始移除 $user_id");

        BulkWarehouseStorage::withoutEvents(function () use ($log, $user_id) {
            BulkWarehouseStorage::whereUserId($user_id)->chunk(1000,function ($storages) use ($user_id, $log){
                foreach ($storages as $index => $storage){

                    DB::beginTransaction();
                    try {
                        $release = config("others.migrate_time");

                        // 清除五个用户的历史记录
                        $histories = BulkStorageHistory::where('container_id',$storage['id'])->whereNull('released_at');
                        foreach ($histories as $history){
                            Helper::writeLog($log, json_encode($history,JSON_UNESCAPED_UNICODE));
                            $history->released_at = $release;
                            $history->save();
                        }

                        // 储位关联的 box / item (软) 删除
                        foreach ($storage->storageBoxes as $box_index => $box){
                            Helper::writeLog($log, json_encode($box,JSON_UNESCAPED_UNICODE));
                            Helper::writeLog(config("others.migrate_log_file"), "为 {$user_id} 移除第{$box_index}个box");
                            foreach ($box->items as $item_index => $boxitem){
                                Helper::writeLog(config("others.migrate_log_file"), "为 {$user_id} 移除第{$item_index}个item");
                                Helper::writeLog($log, json_encode($boxitem,JSON_UNESCAPED_UNICODE));
                                $boxitem->forceDelete();
                            }

                            foreach ($box->boxMap as $map_index => $map){
                                Helper::writeLog(config("others.migrate_log_file"), "为 {$user_id} 移除第 {$map_index} 个 box_map");
                                Helper::writeLog($log, json_encode($map,JSON_UNESCAPED_UNICODE));
                                $map->forceDelete();
                            }

                            $box->forceDelete();
                        }

                        DB::commit();
                    } catch (QueryException $e) {
                        DB::rollback();
                        throw $e; //将exception继续抛出  生产环境可以修改为报错后的操作
                    }

                    Helper::writeLog($log, json_encode($storage, JSON_UNESCAPED_UNICODE));
                    Helper::writeLog(config("others.migrate_log_file"), "为 {$user_id} 移除第{$index}个储位");
                    $storage->user_id = null;
                    $storage->save();


                }
            });
        });

        $end = "-----用户{$user_id}大宗储位移除完毕-----\n";
        echo $end;
        Helper::writeLog(config("others.migrate_log_file"), $end);
    }
}
