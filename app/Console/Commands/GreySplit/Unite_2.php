<?php

namespace App\Console\Commands\GreySplit;

use App\Helper;
use App\WarehousesStorage;
use Cache;
use Godruoyi\Snowflake\LaravelSequenceResolver;
use Godruoyi\Snowflake\Snowflake;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class Unite_2 extends Command
{
    protected $signature = 'unite:2_commodity';

    protected $description = '合并数据回主服务，2_小包';

    public function handle()
    {
        echo "开始合并小包数据回Main \n";
        $log = config('others.split_log_name');
        Helper::writeLog($log, "开始合并小包数据回Main \n");

        $snowflake = new Snowflake(config('snowflake.datacenter_id'), config('snowflake.worker_id'));
        $snowflake->setSequenceResolver(new LaravelSequenceResolver(Cache::store('redis')));

        //一周时间积累的数据量不多，直接取全部数据
        $storages = WarehousesStorage::whereNotNull('commodity_id')->get();
        foreach ($storages as $storage){
            $batchs = $storage->storageCommidty;
            DB::connection("pgsql_main")->transaction(function () use ($storage,$batchs,$snowflake,$log) {
                //覆盖写入储位
                $main_storage = DB::connection("pgsql_main")->table("warehouses_storages")->where([
                    'warehouse_id' => $storage['warehouse_id'],
                    'container_id' => $storage['container_id'],
                ])->first();

                Helper::writeLog($log, json_encode($storage,JSON_UNESCAPED_UNICODE));


                $main_storage->update([
                    'container_id' => $storage['container_id'],
                    'commodity_id' => $storage['commodity_id'],
                    'release_at' => $storage['release_at'],
                    'created_at' => $storage['created_at'],
                    'updated_at' => $storage['updated_at'],
                ]);

                Helper::writeLog($log, json_encode($batchs,JSON_UNESCAPED_UNICODE));
                // 覆盖写入批次
                foreach ($batchs as $batch){
                    DB::connection("pgsql_main")->table("warehouses_storages")->insert([
                        'id' => $snowflake->id(),
                        'container_id' => $main_storage['container_id'],
                        'count' => $batch['count'],
                        'put_on_at' => $batch['put_on_at'],
                        'created_at' => $batch['created_at'],
                        'updated_at' => $batch['updated_at'],
                        'warehouse_id' => $batch['warehouse_id'],
                        'released_at' => $batch['released_at'],
                        'last_paid_at' => $batch['last_paid_at'],
                        'next_paid_at' => $batch['next_paid_at'],
                        'last_executed_at' => $batch['last_executed_at'],
                        'source' => $batch['source'],
                        'mounted_count' => $batch['mounted_count'],
                        'commodity_id' => $batch['commodity_id'],
                        'user_id' => $batch['user_id'],
                    ]);
                };
            });
        }
    }
}
