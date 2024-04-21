<?php

namespace App\Console\Commands\Ones\CommodityStorageMerge\Check;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class MergeStorageCheck extends Command
{
    protected $signature = 'ones:commodity-storage-merge:id-conflict-check:merge-storage-check';

    protected $description = '在表数据合并之后进行一些数据抽查';

    /**
     * 检查思路， commodity and bulk_commodity 各拿出来十个 去查原表，查看是否有问题
     */
    public function handle()
    {
        // ------------------ v2_warehouses_storages 相关表
        $result = DB::table('v2_warehouses_storages')->where('data_type', 'commodity')->limit(10)->get()->keyBy('id');
        $ids = $result->pluck('id')->toArray();
        $result2 = DB::table('temp_warehouses_storages')->whereIn('id', $ids)->get()->keyBy('id');
        $this->info('开始检查：temp_warehouses_storages');
        foreach ($result as $item) {
            if (empty($result2[$item->id])) {
                $this->error('v2_warehouses_storages | ID: ' . $item->id . '旧表 temp_warehouses_storages 查询不到字段');
                return self::FAILURE;
            }
            $newTable = $result2[$item->id];
            foreach (collect($newTable)->keys() as $attribute) {
                if ($item->$attribute != $newTable->$attribute) {
                    $this->error('temp_warehouses_storages | ID: ' . $item->id . ' 合并后字段对应不上，old->' . $attribute . ' = ' . $item->$attribute . '；new->' . $attribute . ' = ' . $newTable->$attribute);
                    return self::FAILURE;
                }
            }
        }

        $result = DB::table('v2_warehouses_storages')->where('data_type', 'bulk_commodity')->limit(10)->get()->keyBy('id');
        $ids = $result->pluck('id')->toArray();
        $result2 = DB::table('bulk_warehouse_storages')->whereIn('id', $ids)->get()->keyBy('id');
        $this->info('开始检查：bulk_warehouse_storages');
        foreach ($result as $item) {
            if (empty($result2[$item->id])) {
                $this->error('v2_warehouses_storages | ID: ' . $item->id . '旧表 bulk_warehouse_storages 查询不到字段');
                return self::FAILURE;
            }
            $newTable = $result2[$item->id];
            foreach (collect($newTable)->keys() as $attribute) {
                if ($item->$attribute != $newTable->$attribute) {
                    $this->error('bulk_warehouse_storages | ID: ' . $item->id . ' 合并后字段对应不上，old->' . $attribute . ' = ' . $item->$attribute . '；new->' . $attribute . ' = ' . $newTable->$attribute);
                    return self::FAILURE;
                }
            }
        }

        // ------------------ v2_warehouses_storage_boxes 相关表
        $result = DB::table('v2_warehouses_storage_boxes')->where('data_type', 'bulk_commodity')->limit(10)->get()->keyBy('id');
        $ids = $result->pluck('id')->toArray();
        $result2 = DB::table('bulk_storage_boxes')->whereIn('id', $ids)->get()->keyBy('id');
        $this->info('开始检查：bulk_storage_boxes');
        foreach ($result as $item) {
            if (empty($result2[$item->id])) {
                $this->error('v2_warehouses_storage_boxes | ID: ' . $item->id . '旧表 bulk_storage_boxes 查询不到字段');
                return self::FAILURE;
            }
            $newTable = $result2[$item->id];
            foreach (collect($newTable)->keys() as $attribute) {
                if ($item->$attribute != $newTable->$attribute) {
                    $this->error('bulk_storage_boxes | ID: ' . $item->id . ' 合并后字段对应不上，old->' . $attribute . ' = ' . $item->$attribute . '；new->' . $attribute . ' = ' . $newTable->$attribute);
                    return self::FAILURE;
                }
            }
        }

        // ------------------ v2_warehouses_storage_box_commodities 相关表
        $result = DB::table('v2_warehouses_storage_box_commodities')->where('data_type', 'bulk_commodity')->limit(10)->get()->keyBy('id');
        $ids = $result->pluck('id')->toArray();
        $result2 = DB::table('bulk_storage_box_items')->whereIn('id', $ids)->get()->keyBy('id');
        $this->info('开始检查：bulk_storage_box_items');
        foreach ($result as $item) {
            if (empty($result2[$item->id])) {
                $this->error('v2_warehouses_storage_box_commodities | ID: ' . $item->id . '旧表 bulk_storage_box_items 查询不到字段');
                return self::FAILURE;
            }
            $newTable = $result2[$item->id];
            foreach (collect($newTable)->keys() as $attribute) {
                if ($item->$attribute != $newTable->$attribute) {
                    $this->error('bulk_storage_box_items | ID: ' . $item->id . ' 合并后字段对应不上，old->' . $attribute . ' = ' . $item->$attribute . '；new->' . $attribute . ' = ' . $newTable->$attribute);
                    return self::FAILURE;
                }
            }
        }

        $result = DB::table('v2_warehouses_storage_box_commodities')->where('data_type', 'commodity')->limit(10)->get()->keyBy('id');
        $ids = $result->pluck('id')->toArray();
        $result2 = DB::table('warehouses_storage_commodities')->whereIn('id', $ids)->get()->keyBy('id');
        $this->info('开始检查：warehouses_storage_commodities');
        foreach ($result as $item) {
            if (empty($result2[$item->id])) {
                $this->error('v2_warehouses_storage_box_commodities | ID: ' . $item->id . '旧表 warehouses_storage_commodities 查询不到字段');
                return self::FAILURE;
            }
            $newTable = $result2[$item->id];
            foreach (collect($newTable)->keys() as $attribute) {
                if ($item->$attribute != $newTable->$attribute) {
                    $this->error('warehouses_storage_commodities | ID: ' . $item->id . ' 合并后字段对应不上，old->' . $attribute . ' = ' . $item->$attribute . '；new->' . $attribute . ' = ' . $newTable->$attribute);
                    return self::FAILURE;
                }
            }
        }

        // ------------------ v2_commodity_warehouses 相关表
        $result = DB::table('v2_commodity_warehouses')->where('data_type', 'bulk_commodity')->limit(10)->get()->keyBy('id');
        $ids = $result->pluck('id')->toArray();
        $result2 = DB::table('temp_bulk_commodity_warehouses')->whereIn('id', $ids)->get()->keyBy('id');
        $this->info('开始检查：temp_bulk_commodity_warehouses');
        foreach ($result as $item) {
            if (empty($result2[$item->id])) {
                $this->error('v2_commodity_warehouses | ID: ' . $item->id . '旧表 temp_bulk_commodity_warehouses 查询不到字段');
                return self::FAILURE;
            }
            $newTable = $result2[$item->id];
            foreach (collect($newTable)->keys() as $attribute) {
                if ($item->$attribute != $newTable->$attribute) {
                    $this->error('temp_bulk_commodity_warehouses | ID: ' . $item->id . ' 合并后字段对应不上，old->' . $attribute . ' = ' . $item->$attribute . '；new->' . $attribute . ' = ' . $newTable->$attribute);
                    return self::FAILURE;
                }
            }
        }

        $result = DB::table('v2_commodity_warehouses')->where('data_type', 'commodity')->limit(10)->get()->keyBy('id');
        $ids = $result->pluck('id')->toArray();
        $result2 = DB::table('commodity_warehouses')->whereIn('id', $ids)->get()->keyBy('id');
        $this->info('开始检查：commodity_warehouses');
        foreach ($result as $item) {
            if (empty($result2[$item->id])) {
                $this->error('v2_commodity_warehouses | ID: ' . $item->id . '旧表 commodity_warehouses 查询不到字段');
                return self::FAILURE;
            }
            $newTable = $result2[$item->id];
            foreach (collect($newTable)->keys() as $attribute) {
                if ($item->$attribute != $newTable->$attribute) {
                    $this->error('commodity_warehouses | ID: ' . $item->id . ' 合并后字段对应不上，old->' . $attribute . ' = ' . $item->$attribute . '；new->' . $attribute . ' = ' . $newTable->$attribute);
                    return self::FAILURE;
                }
            }
        }

        // ------------------ v2_warehouse_inventory_logs 相关表
        $result = DB::table('v2_warehouse_inventory_logs')->where('data_type', 'bulk_commodity')->limit(10)->get()->keyBy('id');
        $ids = $result->pluck('id')->toArray();
        $result2 = DB::table('bulk_warehouse_inventory_logs')->whereIn('id', $ids)->get()->keyBy('id');
        $this->info('开始检查：bulk_warehouse_inventory_logs');
        foreach ($result as $item) {
            if (empty($result2[$item->id])) {
                $this->error('v2_warehouse_inventory_logs | ID: ' . $item->id . '旧表 bulk_warehouse_inventory_logs 查询不到字段');
                return self::FAILURE;
            }
            $newTable = $result2[$item->id];
            foreach (collect($newTable)->keys() as $attribute) {
                if ($item->$attribute != $newTable->$attribute) {
                    $this->error('bulk_warehouse_inventory_logs | ID: ' . $item->id . ' 合并后字段对应不上，old->' . $attribute . ' = ' . $item->$attribute . '；new->' . $attribute . ' = ' . $newTable->$attribute);
                    return self::FAILURE;
                }
            }
        }

        $result = DB::table('v2_warehouse_inventory_logs')->where('data_type', 'commodity')->limit(10)->get()->keyBy('id');
        $ids = $result->pluck('id')->toArray();
        $result2 = DB::table('warehouse_inventory_logs')->whereIn('id', $ids)->get()->keyBy('id');
        $this->info('开始检查：warehouse_inventory_logs');
        foreach ($result as $item) {
            if (empty($result2[$item->id])) {
                $this->error('v2_warehouse_inventory_logs | ID: ' . $item->id . '旧表 warehouse_inventory_logs 查询不到字段');
                return self::FAILURE;
            }
            $newTable = $result2[$item->id];
            foreach (collect($newTable)->keys() as $attribute) {
                if ($item->$attribute != $newTable->$attribute) {
                    $this->error('warehouse_inventory_logs | ID: ' . $item->id . ' 合并后字段对应不上，old->' . $attribute . ' = ' . $item->$attribute . '；new->' . $attribute . ' = ' . $newTable->$attribute);
                    return self::FAILURE;
                }
            }
        }
    }
}
