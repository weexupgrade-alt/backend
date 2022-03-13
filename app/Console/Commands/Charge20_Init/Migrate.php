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
    protected $signature = 'Charge20:migrate';

    protected $description = 'Command description';

    public function handle()
    {
        $logfile = "charge20_migrate";
        $users = []; // todo: 届时需要填写用户列表
        $redis_key = 'migrated_user';

        foreach ($users as $user){
            if (Redis::SISMEMBER($redis_key, $user)) {
                Helper::WriteLog($logfile, "用户已经迁移过数据 {$user}");
                continue;
            }
            Helper::WriteLog($logfile, "开始迁移用户 {$user}");

            DB::beginTransaction();
            try {
                Helper::WriteLog($logfile, "开始迁移小包 {$user}");
                $this->call('init:warehouses-storage', [
                    '--user_id' => $user,
                ]);

                Helper::WriteLog($logfile, "开始迁移大宗 {$user}");

                // 大宗上架时间追溯
                $bulkBoxItems = BulkStorageBoxItem::whereHas('commodity', function (Builder $query) use ($user){
                    $query->where('user_id', $user);
                })->get();

                foreach ($bulkBoxItems as $bulkBoxItem){
                    //因为两个表写入时间不一定在同一秒，则预留前后一秒
                    $fromTime = date("Y-m-d H:i:s", strtotime($bulkBoxItem->created_at) - 1);
                    $toTime = date("Y-m-d H:i:s", strtotime($bulkBoxItem->created_at) + 1);

                    $log = ModelLog::where("created_at", "<=", $toTime)
                        ->where('created_at', '>=', $fromTime)
                        ->where('logable_id', $bulkBoxItem->commodity_id)
                        ->where('change_method', 'change-to-bulk-commodity')
                        ->first();

                    //默认
                    $bulkBoxItem->put_on_at = $bulkBoxItem->created_at;

                    // 如果存在 $log，则为大转小
                    if ($log){
                        $commodity_id = null;
                        if (isset($log->meta['from_commmodity_id'])){
                            $commodity_id = $log->meta['from_commmodity_id'];
                        }else{
                            $commodity = Commodity::firstWhere(['SKU' => $bulkBoxItem->commodity->SKU ]);
                            if ($commodity){
                                $commodity_id = $commodity->id;
                            }else{
                                \App\Helper::writeLog($logfile, "无法找到对应的小包, {$bulkBoxItem->commodity_id}");
                            }
                        }
                        $putOnAtBatch = \App\Console\Commands\Charge20_Init\Helper::retrospect($commodity_id, $log->warehouse_id,$bulkBoxItem->created_at);
                        if (count($putOnAtBatch) == 0){
                            \App\Helper::writeLog($logfile, "追溯不到小包上架记录, {$bulkBoxItem->commodity_id}");
                        }else{
                            $bulkBoxItem->put_on_at = $putOnAtBatch[0]['put_on_at'];
                        }
                    }
                    $bulkBoxItem->save();
                }

                DB::commit();
                Redis::SADD($redis_key, $user);
            } catch(QueryException $ex) {
                DB::rollback();
                Redis::SREM($redis_key, $user);
                \App\Helper::writeLog($logfile, "用户迁移出错，{$user}");
            }
        }
    }
}
