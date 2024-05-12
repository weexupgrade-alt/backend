<?php

namespace App\Console\Commands\Ones\CommodityStorageMerge\Check;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class StorageIdConflictCheck extends Command
{
    protected $signature = 'ones:commodity-storage-merge:id-conflict-check:storage-id-conflict-check';

    protected $description = '依托于新旧id映射表来进行修改的检查';

    public function handle(): void
    {
        $this->pt('开始依托于新旧id映射表来进行检查的修改');

        // 以下为需要检查的表名，和字段
        $tables = [
            'id' => 'temp_warehouses_storages',
            'warehouses_storages_id' => 'warehouses_storage_commodities_backlogs',
            'from_warehouses_storages_id' => 'warehouse_storage_transfer_logs',
            'to_warehouses_storages_id' => 'warehouse_storage_transfer_logs',
            "(meta->>'from_container_id')::BIGINT" => 'warehouse_storage_task_logs',
        ];

        foreach ($tables as $field => $tableName) {
            $this->pt('开始检查：' . $tableName);
            /** @var string $fieldRow */
            $fieldRow = DB::raw($field);
            $result = DB::table($tableName)
                ->whereIn($fieldRow, function ($query) {
                    $query->select('id')->from('warehouses_storage_old_ids_map');
                })->get();
            if ($result->count() > 0) {
                $this->pt('警告！表：' . $tableName . '：字段：' . $field . '；仍然存在旧的储位id：数量为：' . $result->count());
                $this->pt('具体id列表：' . json_encode($result->pluck($field)->toArray()));
                continue;
            }
            $this->pt($tableName . ' 表，字段：' . $field . '正常');
        }

        $tables = [
            'id' => 'temp_bulk_commodity_warehouses',
        ];

        foreach ($tables as $field => $tableName) {
            $this->pt('开始检查：' . $tableName);
            /** @var string $fieldRow */
            $fieldRow = DB::raw($field);
            $result = DB::table($tableName)
                ->whereIn($fieldRow, function ($query) {
                    $query->select('id')->from('commodity_warehouse_old_ids_map');
                })->get();
            if ($result->count() > 0) {
                $this->pt('警告！表：' . $tableName . '：字段：' . $field . '；仍然存在旧的储位id：数量为：' . $result->count());
                $this->pt('具体id列表：' . json_encode($result->pluck($field)->toArray()));
                continue;
            }
            $this->pt($tableName . ' 表，字段：' . $field . '正常');
        }

        $this->pt('检查完毕');
    }

    public function pt($message): void
    {
        echo $message . PHP_EOL;
    }
}
