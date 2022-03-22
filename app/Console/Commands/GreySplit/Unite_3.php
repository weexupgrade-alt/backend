<?php

namespace App\Console\Commands\GreySplit;

use App\BulkCommodityWarehouse;
use App\BulkStorageBox;
use App\BulkStorageBoxItem;
use App\BulkStorageHistory;
use App\BulkWarehouseStorage;
use App\Helper;
use App\WarehousesStorage;
use Cache;
use Godruoyi\Snowflake\LaravelSequenceResolver;
use Godruoyi\Snowflake\Snowflake;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class Unite_3 extends Command
{
    protected $signature = 'unite:3_bulk';

    protected $description = '合并数据回主服务，3_大宗';

    public function handle()
    {
        echo "开始大宗合并回主服务 \n";
        $log = "unite_3_bulk";
        Helper::writeLog($log, "开始大宗合并回主服务 \n");

        $snowflake = new Snowflake(config('snowflake.datacenter_id'), config('snowflake.worker_id'));
        $snowflake->setSequenceResolver(new LaravelSequenceResolver(Cache::store('redis')));

        //1 迁移 box / item
        // 大前提：储位不会冲突、要不是 Main 占了；要不是 Grey 占了
        //那么只需要：
        //1,读取grey 的bulk_warehouse_storage 占用储位，覆盖更新到 main 中
        //2,对于其关联的 box ; items ，也覆盖更新到 main中（如果之前存在删除了，那么更新，并恢复删除；如果是新的上架数据，则写入）
        BulkWarehouseStorage::whereNotNull('user_id')->chunk(1000, function ($items) use ($log, $snowflake) {
            foreach ($items as $grey_storage) {

                Helper::writeLog($log, json_encode($grey_storage, JSON_UNESCAPED_UNICODE));

                //用 grey 的覆盖 main 的即可
                DB::connection("pgsql_main")->table('bulk_warehouse_storages')->where(
                    'id', $grey_storage['id']
                )->update([
                    'user_id' => $grey_storage['user_id'],
                    'type' => $grey_storage['type'],
                    'created_at' => $grey_storage['created_at'],
                    'updated_at' => $grey_storage['updated_at'],
                    'warehouse_id' => $grey_storage['warehouse_id'],
                    'id' => $grey_storage['id'],
                    'source' => $grey_storage['source'],
                    'numeric_container_id' => $grey_storage['numeric_container_id'],
                ]);

                // 这里准确来说，box / item 分为两种情况：
                // 1，box / item 在拆分前已经存在，但是后面 main 已经把这些数据删除了，重新写入即可
                // 2，box / item 在拆分前不存在，则也重新写入
                foreach ($grey_storage->storageBoxes()->withTrashed()->get() as $box) {
                    Helper::writeLog($log, json_encode($box, JSON_UNESCAPED_UNICODE));
                    $box_id = $snowflake->id();
                    DB::connection("pgsql_main")->table('bulk_storage_boxes')->insert([
                        'id' => $box_id,
                        'container_id' => $box['container_id'],
                        'tracking_no' => $box['tracking_no'],
                        'created_at' => $box['created_at'],
                        'updated_at' => $box['updated_at'],
                        'deleted_at' => $box['deleted_at'],
                        'boxId' => $box['boxId'],
                    ]);

                    foreach ($box->items()->withTrashed()->get() as $boxitem) {
                        Helper::writeLog($log, json_encode($boxitem, JSON_UNESCAPED_UNICODE));
                        DB::connection("pgsql_main")->table('bulk_storage_box_items')->insert([
                            'id' => $snowflake->id(),
                            'commodity_id' => $boxitem['commodity_id'],
                            'commodity_type' => $boxitem['commodity_type'],
                            'count' => $boxitem['count'],
                            'created_at' => $boxitem['created_at'],
                            'updated_at' => $boxitem['updated_at'],
                            'box_id' => $box_id,
                            'mounted_count' => $boxitem['mounted_count'],
                            'deleted_at' => $boxitem['deleted_at'],
                        ]);
                    }
                }
            }
        });

        // 还有部分没有按照 box ; items，删除了，并且储位也释放了，从 storage 入口找不到，这部分数据也写回
        $deleted_boxes = BulkStorageBox::onlyTrashed()->where('updated_at', '>', config('others.migrate_time'))->get();
        foreach ($deleted_boxes as $deleted_box) {
            DB::connection("pgsql_main")->table('bulk_storage_boxes')->insert([
                'id' => $deleted_box['id'],
                'container_id' => $deleted_box['container_id'],
                'tracking_no' => $deleted_box['tracking_no'],
                'created_at' => $deleted_box['created_at'],
                'updated_at' => $deleted_box['updated_at'],
                'deleted_at' => $deleted_box['deleted_at'],
                'boxId' => $deleted_box['boxId'],
            ]);
        }

        $deleted_items = BulkStorageBoxItem::onlyTrashed()->where('updated_at','>',config('others.migrate_time'))->get();
        foreach ($deleted_items as $deleted_item){
            DB::connection("pgsql_main")->table('bulk_storage_box_items')->insert([
                'id' => $deleted_item['id'],
                'commodity_id' => $deleted_item['commodity_id'],
                'commodity_type' => $deleted_item['commodity_type'],
                'count' => $deleted_item['count'],
                'created_at' => $deleted_item['created_at'],
                'updated_at' => $deleted_item['updated_at'],
                'box_id' => $deleted_item['box_id'],
                'mounted_count' => $deleted_item['mounted_count'],
                'deleted_at' => $deleted_item['deleted_at'],
            ]);
        }

        // 2 迁移 history
        // 2022-03-19 review
        // 这里的逻辑是不可以简化为：
        // 如果这条的 history 数据，在 main 里面也存在，那么就是这六个用户占的，不管现在Grey有无释放，更新 main 中对应记录即可
        // 如果这条的 history 数据，在 main 里面不存在，那么是6个用户新占的储位记录，插入写回 main 即可

        $histories = BulkStorageHistory::where("updated_at", ">", config("others.migrate_time"))
            ->orderBy("updated_at")
            ->get();
        foreach ($histories as $history) {
            $main_history = DB::connection("pgsql_main")->table('bulk_storage_histories')->where([
                'id' => $history['id'],
            ])->first();
            if ($main_history) {
                DB::connection("pgsql_main")->table('bulk_storage_histories')->where([
                    'id' => $history['id'],
                ])->update([
                    'container_id' => $history['container_id'],
                    'user_id' => $history['user_id'],
                    'type' => $history['type'],
                    'held_at' => $history['held_at'],
                    'released_at' => $history['released_at'],
                    'created_at' => $history['created_at'],
                    'updated_at' => $history['updated_at'],
                    'source' => $history['source'],
                    'last_paid_at' => $history['last_paid_at'],
                    'next_paid_at' => $history['next_paid_at'],
                    'last_executed_at' => $history['last_executed_at'],
                ]);
            } else {
                DB::connection("pgsql_main")->table('bulk_storage_histories')->insert($history->toArray());
            }
        }


        //3 名义库存更新
        $users = explode("\n", trim(Storage::get(config('others.migrate_user_file'))));
        foreach ($users as $user_id) {

            BulkCommodityWarehouse::whereNotNull("commodity_id")->whereHas('commodity', function (Builder $query) use ($user_id) {
                $query->where('user_id', $user_id);
            })->chunk(1000, function ($items) use ($log) {
                foreach ($items as $item) {
                    // 找到对应的一条记录
                    $main_commodity_warehouse = DB::connection("pgsql_main")->table('bulk_commodity_warehouses')->where([
                        'commodity_id' => $item['commodity_id'],
                        'warehouse_id' => $item['warehouse_id']
                    ])->first();

                    DB::connection("pgsql_main")->table('bulk_commodity_warehouses')->where([
                        'id' => $main_commodity_warehouse->id
                    ])->update([
                        'storage_count' => $item['storage_count'],
                        'deleted_at' => $item['deleted_at'],
                        'created_at' => $item['created_at'],
                        'updated_at' => $item['updated_at'],
                    ]);
                }
            });
        }

    }
}
