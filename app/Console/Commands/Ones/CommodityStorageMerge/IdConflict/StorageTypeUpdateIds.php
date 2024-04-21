<?php

namespace App\Console\Commands\Ones\CommodityStorageMerge\IdConflict;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class StorageTypeUpdateIds extends Command
{
    protected $signature = 'ones:commodity-storage-merge:storage-type-update-ids';

    protected $description = '批量修改储位关联id冲突，主要修改小包储位相关以及库存锁定相关的id冲突';

    public function handle(): void
    {
        DB::transaction(function () {
            DB::statement('set statement_timeout=0 ');
            // 先给所有临时表都给清喽
            DB::statement('DROP TABLE IF EXISTS temp_warehouses_storages;');
            DB::statement('DROP TABLE IF EXISTS temp_warehouses_storage_commodities_backlogs;');
            DB::statement('DROP TABLE IF EXISTS temp_warehouse_storage_transfer_logs;');
            DB::statement('DROP TABLE IF EXISTS temp_warehouse_storage_task_logs;');
            DB::statement('DROP TABLE IF EXISTS temp_bulk_commodity_warehouses;');

            // 创建临时表，数据在临时表中进行修改
            DB::unprepared("
        CREATE TABLE temp_warehouses_storages (LIKE warehouses_storages INCLUDING ALL);
INSERT INTO temp_warehouses_storages SELECT * FROM warehouses_storages;
        ");

            $this->info('开始批量替换储位相关的冲突数据');
            // 执行前， 检查下要执行的数量
            $countSql1 = <<<EOF
SELECT COUNT(*) AS count
FROM temp_warehouses_storages AS a
where id in (
    select id from warehouses_storage_old_ids_map 
)
EOF;
            $result = DB::select($countSql1);
            $count = $result[0]->count;

            // 替换储位表 冲突id 数据
            $sql = <<<EOF
update temp_warehouses_storages as a
set id = b.new_id
from warehouses_storage_old_ids_map as b where a.id = b.id
EOF;
            $this->info('执行sql为：' . $sql);
            DB::unprepared($sql);
            $this->info('sql 执行完毕');

            // 执行完毕进行检查，看看 数量是否一致
            $countSql1 = <<<EOF
select count(*) as count from temp_warehouses_storages
where id in (
    select new_id from warehouses_storage_old_ids_map    
)
EOF;
            $result = DB::select($countSql1);
            $count2 = $result[0]->count;
            $this->info('执行前数据量：' . $count . '执行后检查数据量：' . $count2);

            // 创建临时表，数据在临时表中进行修改
            DB::unprepared("
        CREATE TABLE temp_warehouses_storage_commodities_backlogs (LIKE warehouses_storage_commodities_backlogs INCLUDING ALL);
INSERT INTO temp_warehouses_storage_commodities_backlogs SELECT * FROM warehouses_storage_commodities_backlogs;
        ");
            // 执行钱检查， 记录下数量
            // 执行前， 检查下要执行的数量
            $countSql1 = <<<EOF
SELECT COUNT(*) AS count
FROM warehouses_storage_commodities_backlogs AS a
where warehouses_storages_id in (
  select id from warehouses_storage_old_ids_map  
)
EOF;
            $result = DB::select($countSql1);
            $count = $result[0]->count;

            // 替换 warehouses_storage_commodities_backlogs表中储位id数据
            $sql1 = <<<EOF
update warehouses_storage_commodities_backlogs as a
set warehouses_storages_id = b.new_id
from warehouses_storage_old_ids_map as b where a.warehouses_storages_id = b.id
EOF;
            $this->info('执行sql为：' . $sql1);
            DB::unprepared($sql1);
            $this->info('sql 执行完毕');

            // 执行完毕进行检查，看看 数量是否一致
            $countSql1 = <<<EOF
SELECT COUNT(*) AS count
FROM warehouses_storage_commodities_backlogs 
where warehouses_storages_id in (
    select new_id from warehouses_storage_old_ids_map
) 
EOF;
            $result = DB::select($countSql1);
            $count2 = $result[0]->count;
            $this->info('执行前数据量：' . $count . '执行后检查数据量：' . $count2);

            // 创建临时表，数据在临时表中进行修改
            DB::unprepared("
        CREATE TABLE temp_warehouse_storage_transfer_logs (LIKE warehouse_storage_transfer_logs INCLUDING ALL);
INSERT INTO temp_warehouse_storage_transfer_logs SELECT * FROM warehouse_storage_transfer_logs;
        ");
            // 执行完毕进行检查，看看 数量是否一致
            $countSql1 = <<<EOF
SELECT COUNT(*) AS count
FROM warehouse_storage_transfer_logs 
where from_warehouses_storages_id in (
    select id from warehouses_storage_old_ids_map
) 
EOF;
            $result = DB::select($countSql1);
            $count = $result[0]->count;

            // 替换 warehouse_storage_transfer_logs 表中 from_warehouses_storages_id 储位的数据
            $sql2 = <<<EOF
update warehouse_storage_transfer_logs as a
set from_warehouses_storages_id = b.new_id
from warehouses_storage_old_ids_map as b where a.from_warehouses_storages_id = b.id
EOF;
            $this->info('执行sql为：' . $sql2);
            DB::unprepared($sql2);
            $this->info('sql 执行完毕');

            // 执行完毕进行检查，看看 数量是否一致
            $countSql1 = <<<EOF
SELECT COUNT(*) AS count
FROM warehouse_storage_transfer_logs 
where from_warehouses_storages_id in (
    select new_id from warehouses_storage_old_ids_map
) 
EOF;
            $result = DB::select($countSql1);
            $count2 = $result[0]->count;
            $this->info('执行前数据量：' . $count . '执行后检查数据量：' . $count2);

            // 替换 warehouse_storage_transfer_logs 表中 to_warehouses_storages_id 储位的数据
            // 执行完毕进行检查，看看 数量是否一致
            $countSql1 = <<<EOF
SELECT COUNT(*) AS count
FROM warehouse_storage_transfer_logs 
where to_warehouses_storages_id in (
    select id from warehouses_storage_old_ids_map
) 
EOF;
            $result = DB::select($countSql1);
            $count = $result[0]->count;

            $sql3 = <<<EOF
update warehouse_storage_transfer_logs as a
set to_warehouses_storages_id = b.new_id
from warehouses_storage_old_ids_map as b where a.to_warehouses_storages_id = b.id
EOF;
            $this->info('执行sql为：' . $sql3);
            DB::unprepared($sql3);
            $this->info('sql 执行完毕');

            // 执行完毕进行检查，看看 数量是否一致
            $countSql1 = <<<EOF
SELECT COUNT(*) AS count
FROM warehouse_storage_transfer_logs 
where to_warehouses_storages_id in (
    select new_id from warehouses_storage_old_ids_map
) 
EOF;
            $result = DB::select($countSql1);
            $count2 = $result[0]->count;
            $this->info('执行前数据量：' . $count . '执行后检查数据量：' . $count2);

            // 创建临时表，数据在临时表中进行修改
            DB::unprepared("
        CREATE TABLE temp_warehouse_storage_task_logs (LIKE warehouse_storage_task_logs INCLUDING ALL);
INSERT INTO temp_warehouse_storage_task_logs SELECT * FROM warehouse_storage_task_logs;
        ");
            // 执行完毕进行检查，看看 数量是否一致
            $countSql1 = <<<EOF
SELECT COUNT(*) AS count
FROM warehouse_storage_task_logs 
where (meta->>'from_container_id')::BIGINT in (
    select id from warehouses_storage_old_ids_map
) 
EOF;
            $result = DB::select($countSql1);
            $count = $result[0]->count;
            // 替换 warehouse_storage_task_logs 表中，json 字段 meta 里面的 from_container_id 的数据
            $sql4 = <<<EOF
update warehouse_storage_task_logs
set meta = jsonb_set(
    meta::jsonb,
    '{from_container_id}',
    to_jsonb(warehouses_storage_old_ids_map.new_id)::jsonb
)
from warehouses_storage_old_ids_map where
(meta::jsonb->>'from_container_id')::bigint = warehouses_storage_old_ids_map.id
EOF;
            $this->info('执行sql为：' . $sql4);
            DB::unprepared($sql4);
            $this->info('sql 执行完毕');

            // 执行完毕进行检查，看看 数量是否一致
            $countSql1 = <<<EOF
SELECT COUNT(*) AS count
FROM warehouse_storage_task_logs 
where (meta->>'from_container_id')::BIGINT in (
    select new_id from warehouses_storage_old_ids_map
) 
EOF;
            $result = DB::select($countSql1);
            $count2 = $result[0]->count;
            $this->info('执行前数据量：' . $count . '执行后检查数据量：' . $count2);

            $this->info('储位相关id冲突处理完毕');
            $this->info('开始处理库存锁定相关id冲突');
            // 创建临时表，数据在临时表中进行修改
            DB::unprepared("
        CREATE TABLE temp_bulk_commodity_warehouses (LIKE bulk_commodity_warehouses INCLUDING ALL);
INSERT INTO temp_bulk_commodity_warehouses SELECT * FROM bulk_commodity_warehouses;
        ");
            // 执行完毕进行检查，看看 数量是否一致
            $countSql1 = <<<EOF
SELECT COUNT(*) AS count
FROM temp_bulk_commodity_warehouses 
where id in (
    select id from commodity_warehouse_old_ids_map
) 
EOF;
            $result = DB::select($countSql1);
            $count = $result[0]->count;

            // 从id对照表里面去更新 bulk_commodity_warehouses 表冲突id
            $sql = <<<EOF
update temp_bulk_commodity_warehouses as a
set id = b.new_id
from commodity_warehouse_old_ids_map as b where a.id = b.id
EOF;
            $this->info('执行sql为：' . $sql);
            DB::unprepared($sql);
            $this->info('sql 执行完毕');
            // 执行完毕进行检查，看看 数量是否一致
            $countSql1 = <<<EOF
SELECT COUNT(*) AS count
FROM temp_bulk_commodity_warehouses 
where id in (
    select new_id from commodity_warehouse_old_ids_map
) 
EOF;
            $result = DB::select($countSql1);
            $count2 = $result[0]->count;
            $this->info('执行前数据量：' . $count . '执行后检查数据量：' . $count2);
            $this->info('库存锁定相关id冲突处理完毕');
        });
    }
}
