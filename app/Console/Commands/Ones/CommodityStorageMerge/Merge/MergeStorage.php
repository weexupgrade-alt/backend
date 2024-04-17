<?php

namespace App\Console\Commands\Ones\CommodityStorageMerge\Merge;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class MergeStorage extends Command
{
    protected $signature = 'ones:commodity-storage-merge:merge:merge-storage';

    protected $description = '将所有储位相关表合并到新表当中';

    public function handle(): void
    {
        DB::transaction(function () {
            DB::statement('set statement_timeout=0 ');
            // 所有的表数据都给清了，重新写入
            DB::statement("TRUNCATE TABLE v2_warehouses_storages;");
            DB::statement("TRUNCATE TABLE v2_warehouses_storage_boxes;");
            DB::statement("TRUNCATE TABLE v2_warehouses_storage_box_commodities;");
            DB::statement("TRUNCATE TABLE v2_commodity_warehouses;");
            DB::statement("TRUNCATE TABLE v2_warehouse_inventory_logs;");

            $this->info('开始处理大宗小包储位表合并');
            $sql = <<<EOF
insert into v2_warehouses_storages (id, container_id, warehouse_id, data_type, commodity_id, user_id, type, source, storage_area, release_at, maxcount, is_full, lock_count, take_batch_id, take_batch_time, numeric_container_id, created_at, updated_at)
select id, CAST(container_id as varchar), warehouse_id, 'commodity' as data_type, commodity_id, NULL as user_id, NULL as type, NULL as source, storage_area, release_at, maxcount, is_full, lock_count, take_batch_id, take_batch_time, NULL as numeric_container_id, created_at, updated_at from temp_warehouses_storages
UNION ALL
select id, container_id, warehouse_id, 'bulk_commodity' as data_type, NULL as commodity_id, user_id, type, source, NULL as storage_area, NULL as release_at, NULL as maxcount, NULL as is_full, NULL as lock_count, NULL as take_batch_id, NULL as take_batch_time, numeric_container_id, created_at, updated_at from bulk_warehouse_storages;
EOF;
            // 执行sql
            $this->line('执行sql为：' . $sql);
            DB::unprepared($sql);
            $this->info('sql 执行完毕');

            $this->info('将大宗储位箱子表合并到新表当中');
            $sql = <<<EOF
insert into v2_warehouses_storage_boxes (id, data_type, container_id, tracking_no, "boxId", storage_area, created_at, updated_at, deleted_at)
select id, 'bulk_commodity' as data_type, container_id, tracking_no, "boxId", NULL as storage_area, created_at, updated_at, deleted_at from bulk_storage_boxes;
EOF;
            // 执行sql
            $this->line('执行sql为：' . $sql);
            DB::unprepared($sql);
            $this->info('sql 执行完毕');

            $this->info('将大宗储位箱子商品表和小包批次表合并到新表当中');
            $sql = <<<EOF
insert into v2_warehouses_storage_box_commodities (id, data_type, commodity_type, commodity_id, warehouse_id, container_id, storage_batch_id, box_id, count, mounted_count, put_on_at, storage_area, released_at, last_paid_at, last_executed_at, next_paid_at, source, source_id, user_id, currency, remark, created_at, updated_at, deleted_at)
select id, 'bulk_commodity' as data_type, commodity_type, commodity_id, NULL as warehouse_id, NULL as container_id, storage_batch_id, box_id, count, mounted_count, put_on_at, NULL as storage_area, NULL as released_at, last_paid_at, last_executed_at, next_paid_at, NULL as source, NULL as source_id, NULL as user_id, NULL as currency, NULL as remark, created_at, updated_at, deleted_at from bulk_storage_box_items
UNION ALL
select id, 'commodity' as data_type, NULL as commodity_type, commodity_id, warehouse_id, container_id, NULL as storage_batch_id, NULL as box_id, count, mounted_count, put_on_at, storage_area, released_at, last_paid_at, last_executed_at, next_paid_at, source, source_id, user_id, currency, remark, created_at, updated_at, deleted_at from warehouses_storage_commodities;
EOF;
            // 执行sql
            $this->line('执行sql为：' . $sql);
            DB::unprepared($sql);
            $this->info('sql 执行完毕');

            $this->info('将大宗小包储位锁定表合并到新表当中');
            // 开始进行合并
            $sql = <<<EOF
insert into v2_commodity_warehouses (id, data_type, commodity_id, warehouse_id, total_mounted_count, sorting_count, created_at, updated_at, deleted_at)
select id, 'bulk_commodity' as data_type, commodity_id, warehouse_id, total_mounted_count, sorting_count, created_at, updated_at, deleted_at from temp_bulk_commodity_warehouses
UNION ALL
select id, 'commodity' as data_type, commodity_id, warehouse_id, total_mounted_count, sorting_count, created_at, updated_at, deleted_at from commodity_warehouses;
EOF;
            // 执行sql
            $this->line('执行sql为：' . $sql);
            DB::unprepared($sql);
            $this->info('sql 执行完毕');

            $this->info('将大宗小包储位出入库日志2024年数据合并到新表当中');
            // 开始进行合并
            $sql = <<<EOF
insert into v2_warehouse_inventory_logs (
    id,
    data_type,
    logable_type, logable_id, event,
    meta, warehouse_id, change_method,
    add_quantity, deduce_quantity, before_quantity, after_quantity,
    commodity_id, commodity_name, commodity_barcode,
    container_id, container,
    order_id, order_no, entry_id, entry_no,
    user_id, order_type,
    request_id, remark,
    storage_area_old, total_quantity, before_maxcount, after_maxcount, storage_area,
    deleted_at, created_at, updated_at
)
select 
    id, 'bulk_commodity' as data_type,
    logable_type, logable_id, event,
    meta, warehouse_id, change_method,
    add_quantity, deduce_quantity, before_quantity, after_quantity,
    commodity_id, commodity_name, commodity_barcode,
    container_id, container,
    order_id, order_no, entry_id, entry_no,
    user_id, order_type,
    request_id, NULL as remark,
    NULL as storage_area_old, NULL as total_quantity, NULL as before_maxcount, NULL as after_maxcount, NULL as storage_area,
    CAST(NULL AS TIMESTAMP) as deleted_at, created_at, updated_at
from bulk_warehouse_inventory_logs where created_at >= '2024-01-01 00:00:00'
UNION ALL
select 
    id, 'commodity' as data_type,
    NULL as logable_type, NULL as logable_id, NULL as event,
    NULL as meta, warehouse_id, change_method,
    add_quantity, deduce_quantity, before_quantity, after_quantity,
    commodity_id, NULL as commodity_name, NULL as commodity_barcode,
    container_id, NULL as container, 
    NULL as order_id, NULL as order_no, NULL as entry_id, NULL as entry_no,
    user_id, NULL as order_type,
    request_id, remark,
    storage_area_old, total_quantity, before_maxcount, after_maxcount, storage_area,
    NULL as deleted_at, created_at, updated_at
from warehouse_inventory_logs where created_at >= '2024-01-01 00:00:00'; 
EOF;
            // 执行sql
            $this->line('执行sql为：' . $sql);
            DB::unprepared($sql);
            $this->info('sql 执行完毕');
        });
    }
}
