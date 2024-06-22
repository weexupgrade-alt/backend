<?php

namespace App\Console\Commands\Ones\BigSmallMergeBulkStorage3;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class BulkStorage3UpdateOldTableName extends Command
{
    protected $signature = 'ones:big-small-merge-three-stage:bulk-storage3-update-old-table-name {--rollback=0}';

    protected $description = '大宗储位3.0发布结束后，修改旧表的名称统一加v1前缀';

    public function handle()
    {
        // rollback 参数
        $rollback = $this->option('rollback');

        $this->info('开始修改弃用表的名称');
        // 修改旧表名称
        $tableNameMaps = [
            // 小包头程表
            'warehouse_entries' => 'v1_warehouse_entries',
            'warehouse_entry_boxes' => 'v1_warehouse_entry_boxes',
            'warehouse_entry_box_items' => 'v1_warehouse_entry_box_items',
            //大宗头程表
            'bulk_warehouse_entries' => 'v1_bulk_warehouse_entries',
            'bulk_warehouse_entry_boxes' => 'v1_bulk_warehouse_entry_boxes',
            //storage_histories表
            'bulk_storage_histories' => 'v1_bulk_storage_histories',
            'storage_histories' => 'v1_storage_histories',
            //上架批次表
            'bulk_warehouses_put_storage_batch' => 'v1_bulk_warehouses_put_storage_batch',
            'bulk_warehouses_put_commodity_batch' => 'v1_bulk_warehouses_put_commodity_batch',
            'warehouses_put_commodity_batch' => 'v1_warehouses_put_commodity_batch',
            'warehouses_put_storage_batch' => 'v1_warehouses_put_storage_batch',
        ];
        if (intval($rollback) == 1) {
            $this->info('执行回滚流程');
            $tableNameMaps = array_flip($tableNameMaps);
        }

        foreach ($tableNameMaps as $oldName => $newName) {
            $sql = "ALTER TABLE {$oldName} RENAME TO {$newName}";
            $this->info('开始修改：' . $sql);
            DB::statement($sql);
        }

        $this->info('全部表明修改成功！');
    }
}
