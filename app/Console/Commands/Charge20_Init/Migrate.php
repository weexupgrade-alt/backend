<?php

namespace App\Console\Commands\Charge20_Init;

use App\BulkStorageBoxItem;
use App\Commodity;
use App\Helper;
use App\ModelLog;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;

/**
 * 新仓租用户迁移脚本
 */
class Migrate extends Command
{
    protected $signature = 'Charge20:migrate {--user_id=""}';

    protected $description = 'Command description';

    public function handle()
    {
        $logfile = "charge20_migrate";
        $redis_key = 'migrated_user';

        $user_id = $this->option('user_id');
        if (!$user_id){
            dd("没有传入 user_id ");
        }
//        if (Redis::SISMEMBER($redis_key, $user_id)) {
//            Helper::WriteLog($logfile, "用户已经迁移过数据 {$user_id}");
//            return;
//        }
        Helper::WriteLog($logfile, "开始迁移用户 {$user_id}");

        DB::beginTransaction();
        try {
            Helper::WriteLog($logfile, "开始迁移小包 {$user_id}");
            $this->call('init:warehouses-storage', [
                '--user_id' => $user_id,
            ]);

            Helper::WriteLog($logfile, "开始迁移大宗 {$user_id}");

            // 大宗上架时间追溯
            $bulkBoxItems = BulkStorageBoxItem::whereHas('commodity', function (Builder $query) use ($user_id){
                $query->where('user_id', $user_id);
            })->get();

            foreach ($bulkBoxItems as $bulkBoxItem){
                //因为两个表写入时间不一定在同一秒，则预留前后一秒
                $fromTime = date("Y-m-d H:i:s", strtotime($bulkBoxItem->created_at) - 1);
                $toTime = date("Y-m-d H:i:s", strtotime($bulkBoxItem->created_at) + 1);

                // todo: 需要还原
//                $log = ModelLog::where("created_at", "<=", $toTime)
//                    ->where('created_at', '>=', $fromTime)
//                    ->where('logable_id', $bulkBoxItem->commodity_id)
//                    ->where('change_method', 'change-to-bulk-commodity')
//                    ->first();

                //默认
                $bulkBoxItem->put_on_at = $bulkBoxItem->created_at;
                $bulkBoxItem->save();

                // 如果存在 $log，则为大转小
//                if ($log){
//                    $commodity_id = null;
//                    if (isset($log->meta['from_commmodity_id'])){
//                        $commodity_id = $log->meta['from_commmodity_id'];
//                    }else{
//                        $commodity = Commodity::firstWhere(['SKU' => $bulkBoxItem->commodity->SKU ]);
//                        if ($commodity){
//                            $commodity_id = $commodity->id;
//                        }else{
//                            Helper::writeLog($logfile, "无法找到对应的小包, {$bulkBoxItem->commodity_id}");
//                        }
//                    }
//                    $putOnAtBatch = \App\Console\Commands\Charge20_Init\Helper::retrospect($commodity_id, $log->warehouse_id,$bulkBoxItem->created_at);
//                    if (count($putOnAtBatch) == 0){
//                        Helper::writeLog($logfile, "追溯不到小包上架记录, {$bulkBoxItem->commodity_id}");
//                    }else{
//                        Helper::writeLog($logfile, "成功还原上架时间, {$putOnAtBatch[0]['put_on_at']}");
//                        $bulkBoxItem->put_on_at = $putOnAtBatch[0]['put_on_at'];
//                    }
//                }

            }

            DB::commit();
            Redis::SADD($redis_key, $user_id);
        } catch(QueryException $ex) {
            DB::rollback();
            Redis::SREM($redis_key, $user_id);
            Helper::writeLog($logfile, "用户迁移出错，{$user_id}");
            Helper::writeLog($logfile, "用户迁移出错".$ex->getMessage());
        }
    }
}
