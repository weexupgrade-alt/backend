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
        // 修改 charge_detail
        $query = DB::table('charge_detail')
            ->where('chargeable_type', 'App\BulkCommodity');

        $this->info('开始处理：charge_detail');
        // 首先拿取出来这次修改的id数，方便后续回溯
        Helper::writeLog('clear-data-and-rename-log', '准备批量修改 charge_detail 表，将其中的 App\BulkCommodity 修改为：App\Commodity');
        Helper::writeLog('clear-data-and-rename-log', '改动的id列表为：');
        Helper::writeLog('clear-data-and-rename-log', json_encode($result->pluck('id')->toArray()));
        $query->update([
            'chargeable_type' => 'App\Commodity'
        ]);
        Helper::writeLog('clear-data-and-rename-log', 'charge_detail 表修改完毕');


        // 修改  audits_2024
        $query = DB::table('audits_2024')
            ->where('auditable_type', 'App\BulkCommodity');

        $this->info('开始处理：auditable_type');
        Helper::writeLog('clear-data-and-rename-log', '准备批量修改 audits_2024 表，将其中的 App\BulkCommodity 修改为：App\Commodity');
        Helper::writeLog('clear-data-and-rename-log', '改动的id列表为：');
        Helper::writeLog('clear-data-and-rename-log', json_encode($result->pluck('id')->toArray()));
        $query->update([
            'auditable_type' => 'App\Commodity',
        ]);
        Helper::writeLog('clear-data-and-rename-log', 'audits_2024 表修改完毕');


        // warehouse_handle_items
        $query = DataScopePermission::query()
            ->where('handleable_type', 'App\BulkCommodity');

        $this->info('开始处理：warehouse_handle_items');
        Helper::writeLog('clear-data-and-rename-log', '准备批量修改 warehouse_handle_items 表，将其中的 App\BulkCommodity 修改为：App\Commodity');
        Helper::writeLog('clear-data-and-rename-log', '改动的id列表为：');
        Helper::writeLog('clear-data-and-rename-log', json_encode($result->pluck('id')->toArray()));
        $query->update([
            'handleable_type' => 'App\Commodity',
        ]);
        Helper::writeLog('clear-data-and-rename-log', 'warehouse_handle_items 表修改完毕');

        // v2_warehouse_inventory_logs
        // WarehouseInventoryLog
        $query = WarehouseInventoryLog::query()
            ->where('logable_type', 'App\BulkCommodity');

        $this->info('开始处理：warehouse_inventory_logs');
        Helper::writeLog('clear-data-and-rename-log', '准备批量修改 warehouse_inventory_logs 表，将其中的 App\BulkCommodity 修改为：App\Commodity');
        Helper::writeLog('clear-data-and-rename-log', '改动的id列表为：');
        Helper::writeLog('clear-data-and-rename-log', json_encode($result->pluck('id')->toArray()));
        $query->update([
            'logable_type' => 'App\Commodity',
        ]);
        Helper::writeLog('clear-data-and-rename-log', 'warehouse_inventory_logs 表修改完毕');

        // v2_warehouse_inventory_log_histories
        $query = DB::table('vwarehouse_inventory_log_histories')
            ->where('logable_type', 'App\BulkCommodity');

        $this->info('开始处理：warehouse_inventory_log_histories');
        Helper::writeLog('clear-data-and-rename-log', '准备批量修改 warehouse_inventory_log_histories 表，将其中的 App\BulkCommodity 修改为：App\Commodity');
        Helper::writeLog('clear-data-and-rename-log', '改动的id列表为：');
        Helper::writeLog('clear-data-and-rename-log', json_encode($result->pluck('id')->toArray()));
        $query->update([
            'logable_type' => 'App\Commodity',
        ]);
        Helper::writeLog('clear-data-and-rename-log', 'warehouse_inventory_log_histories 表修改完毕');
    }
}
