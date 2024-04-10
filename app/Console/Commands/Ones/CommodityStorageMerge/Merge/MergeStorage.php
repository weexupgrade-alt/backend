<?php

namespace App\Console\Commands\Ones\CommodityStorageMerge\Merge;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class MergeStorage extends Command
{
    protected $signature = 'ones:commodity-storage-merge:merge:merge-storage';

    protected $description = '将大小储位表合并到新表当中';

    public function handle(): void
    {
        $sql = <<<EOF
insert into v2_warehouses_storages (id, container_id, warehouse_id, data_type, commodity_id, user_id, type, source, storage_area, release_at, maxcount, is_full, lock_count, take_batch_id, take_batch_time, numeric_container_id, created_at, updated_at)
select id, CAST(container_id as varchar), warehouse_id, 'commodity' as data_type, commodity_id, NULL as user_id, NULL as type, NULL as source, storage_area, release_at, maxcount, is_full, lock_count, take_batch_id, take_batch_time, NULL as numeric_container_id, created_at, updated_at from warehouses_storages
UNION ALL
select id, container_id, warehouse_id, 'bulk_commodity' as data_type, NULL as commodity_id, user_id, type, source, NULL as storage_area, NULL as release_at, NULL as maxcount, NULL as is_full, NULL as lock_count, NULL as take_batch_id, NULL as take_batch_time, numeric_container_id, created_at, updated_at from bulk_warehouse_storages;
EOF;
        // 执行sql
        $this->line('执行sql为：' . $sql);
        DB::unprepared($sql);
        $this->info('sql 执行完毕');
    }
}
