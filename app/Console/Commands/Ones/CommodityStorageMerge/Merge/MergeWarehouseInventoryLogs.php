<?php

namespace App\Console\Commands\Ones\CommodityStorageMerge\Merge;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class MergeWarehouseInventoryLogs extends Command
{
    protected $signature = 'ones:commodity-storage-merge:merge:merge-warehouse-inventory-logs';

    protected $description = '将大宗小包储位出入库日志2024年数据合并到新表当中';

    public function handle(): void
    {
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
    }
}
