<?php

namespace App\Console\Commands\Ones\CommodityStorageMerge\Merge;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class MergeStorageBoxes extends Command
{
    protected $signature = 'ones:commodity-storage-merge:merge:merge-storage-boxes';

    protected $description = '将大宗储位箱子表合并到新表当中';

    public function handle(): void
    {
        $sql = <<<EOF
insert into v2_warehouses_storage_boxes (id, data_type, container_id, tracking_no, "boxId", storage_area, created_at, updated_at, deleted_at)
select id, 'bulk_commodity' as data_type, container_id, tracking_no, "boxId", NULL as storage_area, created_at, updated_at, deleted_at from bulk_storage_boxes;
EOF;
        // 执行sql
        $this->line('执行sql为：' . $sql);
        DB::unprepared($sql);
        $this->info('sql 执行完毕');
    }
}
