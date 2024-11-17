<?php

namespace App\Console\Commands\Ones\ClearDataCommand;

use App\DataScopePermission;
use App\Helper;
use App\WarehouseInventoryLog;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ClearBulkCommodityData extends Command
{
    protected $signature = 'ones:clear-data-command:clear-bulk-commodity-data';

    protected $description = '一些表里面写死的有BulkCommodity，此脚本清楚这些数据，改为Commodity';

    public function handle()
    {
        DB::statement('SET statement_timeout = 0;');
        $modelList = [
            'App\BulkCommodity' => 'App\Commodity',
            'App\BulkWarehouseEntry' => 'App\WarehouseEntry',
            'App\BulkWarehouseEntryBox' => 'App\WarehouseEntryBox',
            'App\BulkWarehouseEntryBoxItem' => 'App\WarehouseEntryBoxItem',
        ];

        foreach ($modelList as $modelName => $toModelName) {
            // 修改 charge_detail
//            $query = DB::table('charge_detail')
//                ->where('chargeable_type', $modelName);
//
//            $this->info('开始处理：charge_detail for ' . $modelName);
//            // 首先拿取出来这次修改的id数，方便后续回溯
//            Helper::writeLog('clear-data-and-rename-log', '准备批量修改 charge_detail 表，将其中的 ' . $modelName . ' 修改为：' . $toModelName);
//            Helper::writeLog('clear-data-and-rename-log', '改动的id列表为：');
//            Helper::writeLog('clear-data-and-rename-log', json_encode($query->pluck('id')->toArray()));
//            $query->update([
//                'chargeable_type' => $toModelName
//            ]);
//            Helper::writeLog('clear-data-and-rename-log', 'charge_detail 表修改完毕');


            // 修改  audits_2024
//            $query = DB::table('audits_2024')
//                ->where('auditable_type', $modelName);
//
//            $this->info('开始处理：auditable_type for ' . $modelName);
//            Helper::writeLog('clear-data-and-rename-log', '准备批量修改 audits_2024 表，将其中的 ' . $modelName . ' 修改为：' . $toModelName);
//            Helper::writeLog('clear-data-and-rename-log', '改动的id列表为：');
//            Helper::writeLog('clear-data-and-rename-log', json_encode($query->pluck('id')->toArray()));
//            $query->update([
//                'auditable_type' => $toModelName,
//            ]);
//            Helper::writeLog('clear-data-and-rename-log', 'audits_2024 表修改完毕');


            // warehouse_handle_items
            $query = DataScopePermission::query()
                ->where('handleable_type', $modelName);

            $this->info('开始处理：warehouse_handle_items for ' . $modelName);
            Helper::writeLog('clear-data-and-rename-log', '准备批量修改 warehouse_handle_items 表，将其中的 ' . $modelName . ' 修改为：' . $toModelName);
            Helper::writeLog('clear-data-and-rename-log', '改动的id列表为：');
            Helper::writeLog('clear-data-and-rename-log', json_encode($query->pluck('id')->toArray()));
            $query->update([
                'handleable_type' => $toModelName,
            ]);
            Helper::writeLog('clear-data-and-rename-log', 'warehouse_handle_items 表修改完毕');

            // v2_warehouse_inventory_logs
            // WarehouseInventoryLog
            $query = WarehouseInventoryLog::query()
                ->where('logable_type', $modelName);

            $this->info('开始处理：warehouse_inventory_logs for ' . $modelName);
            Helper::writeLog('clear-data-and-rename-log', '准备批量修改 warehouse_inventory_logs 表，将其中的 ' . $modelName . ' 修改为：' . $toModelName);
            Helper::writeLog('clear-data-and-rename-log', '改动的id列表为：');
            Helper::writeLog('clear-data-and-rename-log', json_encode($query->pluck('id')->toArray()));
            $query->update([
                'logable_type' => $toModelName,
            ]);
            Helper::writeLog('clear-data-and-rename-log', 'warehouse_inventory_logs 表修改完毕');

            // v2_warehouse_inventory_log_histories
            $query = DB::table('warehouse_inventory_log_histories')
                ->where('logable_type', $modelName);

            $this->info('开始处理：warehouse_inventory_log_histories for ' . $modelName);
            Helper::writeLog('clear-data-and-rename-log', '准备批量修改 warehouse_inventory_log_histories 表，将其中的 ' . $modelName . ' 修改为：' . $toModelName);
            Helper::writeLog('clear-data-and-rename-log', '改动的id列表为：');
            Helper::writeLog('clear-data-and-rename-log', json_encode($query->pluck('id')->toArray()));
            $query->update([
                'logable_type' => $toModelName,
            ]);
            Helper::writeLog('clear-data-and-rename-log', 'warehouse_inventory_log_histories 表修改完毕');

            // reconcile_logs
//            $query = DB::table('reconcile_logs')
//                ->where('logable_type', $modelName);
//
//            $this->info('开始处理：reconcile_logs for ' . $modelName);
//            Helper::writeLog('clear-data-and-rename-log', '准备批量修改 reconcile_logs 表，将其中的 ' . $modelName . ' 修改为：' . $toModelName);
//            Helper::writeLog('clear-data-and-rename-log', '改动的id列表为：');
//            Helper::writeLog('clear-data-and-rename-log', json_encode($query->pluck('id')->toArray()));
//            $query->update([
//                'logable_type' => $toModelName,
//            ]);
//            Helper::writeLog('clear-data-and-rename-log', 'reconcile_logs 表修改完毕');
        }
    }
}
