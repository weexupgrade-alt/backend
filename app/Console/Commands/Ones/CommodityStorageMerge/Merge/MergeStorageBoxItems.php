<?php

namespace App\Console\Commands\Ones\CommodityStorageMerge\Merge;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class MergeStorageBoxItems extends Command
{
    protected $signature = 'ones:commodity-storage-merge:merge:merge-storage-items';

    protected $description = '将大宗储位箱子商品表和小包批次表合并到新表当中';

    public function handle(): void
    {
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
    }
}
