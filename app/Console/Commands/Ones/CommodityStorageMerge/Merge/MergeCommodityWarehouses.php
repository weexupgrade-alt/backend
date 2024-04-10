<?php

namespace App\Console\Commands\Ones\CommodityStorageMerge\Merge;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class MergeCommodityWarehouses extends Command
{
    protected $signature = 'ones:commodity-storage-merge:merge:merge-commodity-warehouses';

    protected $description = '将大宗小包储位锁定表合并到新表当中';

    public function handle(): void
    {
        // 开始进行合并
        $sql = <<<EOF
insert into v2_commodity_warehouses (id, data_type, commodity_id, warehouse_id, total_mounted_count, sorting_count, created_at, updated_at, deleted_at)
select id, 'bulk_commodity' as data_type, commodity_id, warehouse_id, total_mounted_count, sorting_count, created_at, updated_at, deleted_at from bulk_commodity_warehouses
UNION ALL
select id, 'commodity' as data_type, commodity_id, warehouse_id, NULL as total_mounted_count, sorting_count, created_at, updated_at, deleted_at from commodity_warehouses;
EOF;
        // 执行sql
        $this->line('执行sql为：' . $sql);
        DB::unprepared($sql);
        $this->info('sql 执行完毕');
    }
}
