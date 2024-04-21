<?php

namespace App\Console\Commands\Ones\CommodityStorageMerge;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class UpdateOldTableName extends Command
{
    protected $signature = 'ones:commodity-storage-merge:update-old-table-name  {--rollback=0}';

    protected $description = '发布结束后，修改旧表的名称';

    public function handle()
    {
        // rollback 参数
        $rollback = $this->option('rollback');

        $this->info('开始修改弃用表的名称');
        // 修改旧表名称
        $tableNameMaps = [
            // 储位
            'warehouses_storages' => 'v1_warehouses_storages',
            'bulk_warehouse_storages' => 'v1_bulk_warehouse_storages',
            // 储位箱子
            'bulk_storage_boxes' => 'v1_bulk_storage_boxes',
            // 储位箱子物品 + 小包批次表
            'bulk_storage_box_items' => 'v1_bulk_storage_box_items',
            'warehouses_storage_commodities' => 'v1_warehouses_storage_commodities',
            // 库存锁定表
            'bulk_commodity_warehouses' => 'v1_bulk_commodity_warehouses',
            'commodity_warehouses' => 'v1_commodity_warehouses',
            // 出入库日志
            'bulk_warehouse_inventory_logs' => 'v1_bulk_warehouse_inventory_logs',
            'warehouse_inventory_logs' => 'v1_warehouse_inventory_logs',
            // 产品
            'commodities' => 'v1_commodities',
            'bulk_commodities' => 'v1_bulk_commodities',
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
