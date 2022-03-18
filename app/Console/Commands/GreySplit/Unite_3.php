<?php

namespace App\Console\Commands\GreySplit;

use App\BulkStorageHistory;
use App\Helper;
use App\WarehousesStorage;
use Cache;
use Godruoyi\Snowflake\LaravelSequenceResolver;
use Godruoyi\Snowflake\Snowflake;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class Unite_3 extends Command
{
    protected $signature = 'Combination:3_bulk';

    protected $description = '合并数据回主服务，3_大宗';

    public function handle()
    {
        echo "开始大宗合并回主服务 \n";
        Helper::writeLog(config('others.split_log_name'), "开始大宗合并回主服务 \n");

        $snowflake = new Snowflake(config('snowflake.datacenter_id'), config('snowflake.worker_id'));
        $snowflake->setSequenceResolver(new LaravelSequenceResolver(Cache::store('redis')));

        //一周时间积累的数据量不多，直接取全部数据
        //以 history 为入口
        $histories = BulkStorageHistory::where("updated_at", ">=", "2022-03-26 00:00:00")
            ->orderBy("updated_at")
            ->get();

        foreach ($histories as $grey_history) {
            $grey_container = $grey_history->container; //灰度的大宗储位

            //取到 Main 对应的大宗储位
            $main_container = DB::connection("pgsql_main")->table('bulk_warehouse_storages')->where(
                 'id', $grey_container['id']
            )->first();

            // 如果储位拆分前，是迁移用户占的，拆分后还是迁移用户占的，那么用 Grey 的覆盖 Main 的
            if ($grey_container['user_id'] == $main_container['user_id']) {
                // 那么这条 history 记录在拆分前已经存在了，grey 覆盖 main
                $main_history = DB::connection("pgsql_main")->table('bulk_storage_histories')->find($grey_history['id']);
                $main_history->update([
                    'type' => $grey_history['type'],
                    'held_at' => $grey_history['held_at'],
                    'released_at' => $grey_history['released_at'],
                    'created_at' => $grey_history['created_at'],
                    'updated_at' => $grey_history['updated_at'],
                    'source' => $grey_history['source'],
                    'last_paid_at' => $grey_history['last_paid_at'],
                    'next_paid_at' => $grey_history['next_paid_at'],
                    'last_executed_at' => $grey_history['last_executed_at']
                ]);
                // 因为之前已经把储位的 box / item 删除清掉了，那么用 grey 的重写写入
                foreach ($grey_container->storageBoxes as $box) {
                    $box_id = $snowflake->id();
                    DB::connection("pgsql_main")->table('bulk_storage_boxes')->insert([
                        'id' => $box_id,
                        'container_id' => $main_container['id'],
                        'tracking_no' => $box['tracking_no'],
                        'created_at' => $box['created_at'],
                        'updated_at' => $box['updated_at'],
                        'deleted_at' => $box['deleted_at'],
                        'boxId' => $box['boxId'],
                    ]);
                    foreach ($box->items as $item) {
                        DB::connection("pgsql_main")->table('bulk_storage_box_items')->insert([
                            'id' => $snowflake->id(),
                            'commodity_id' => $item['commodity_id'],
                            'commodity_type' => $item['commodity_type'],
                            'count' => $item['count'],
                            'created_at' => $item['created_at'],
                            'updated_at' => $item['updated_at'],
                            'box_id' => $box_id,
                            'mounted_count' => $item['mounted_count'],
                            'deleted_at' => $item['deleted_at'],
                        ]);
                    }
                }
                continue;
            }


            if ($grey_container['user_id'] != $main_container['user_id']) {
                // 如果储位有变动，那么分两种情况：

                //1,分拆的时候这个用户（6个之一）在占某储位，合并的时候已经是其他用户（非6个之一）在占用；
                //(此时 grey 的user_id 为null; main 的 user_id 为不为null;)
                //这种情况，说明这个储位在Grey释放过，需要把真正的释放时间回调回 main
                if ($grey_container['user_id'] == null ){
                    $main_history = DB::connection("pgsql_main")->table('bulk_storage_histories')->find($grey_history['id']);
                    $main_history->update([
                        'type' => $grey_history['type'],
                        'held_at' => $grey_history['held_at'],
                        'released_at' => $grey_history['released_at'],
                        'created_at' => $grey_history['created_at'],
                        'updated_at' => $grey_history['updated_at'],
                        'source' => $grey_history['source'],
                        'last_paid_at' => $grey_history['last_paid_at'],
                        'next_paid_at' => $grey_history['next_paid_at'],
                        'last_executed_at' => $grey_history['last_executed_at']
                    ]);
                }

                //2, 分拆的时候这个储位没有被6个用户中任何一个占用，合并的时候，被这6个用户之一占用了；那么这条history是新增的记录：
                //   那么要把这一条 history 记录写入 main；
                if ($grey_container['user_id'] != null){
                    DB::connection("pgsql_main")->table('bulk_storage_histories')->insert($grey_history->toArray());
                }
            }
        }

    }
}
