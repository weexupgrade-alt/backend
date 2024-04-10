<?php

namespace App\Console\Commands\Ones\CommodityStorageMerge\IdConflict;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class CommodityWarehousesUpdateIds extends Command
{
    protected $signature = 'ones:commodity-storage-merge:id-conflict:commodity-warehouses-update-ids';

    protected $description = '批量更新库存锁定表id冲突字段';

    public function handle(): void
    {
        // 从id对照表里面去更新 bulk_commodity_warehouses 表冲突id
        $sql = <<<EOF
update bulk_commodity_warehouses as a
set id = b.new_id
from commodity_warehouse_old_ids_map as b where a.id = b.id
EOF;

        $this->line('执行sql为：' . $sql);
        DB::unprepared($sql);
        $this->info('sql 执行完毕');
    }
}
