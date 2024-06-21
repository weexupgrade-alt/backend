<?php

namespace App\Console\Commands\Ones\BigSmallMergeBulkStorage3\InventoryLogs;

use Illuminate\Console\Command;
use Illuminate\Console\ConfirmableTrait;
use Illuminate\Support\Facades\DB;

/**
 * 此脚本合并小包和大宗inventory_logs数据到新表
 */
class OneMergeInventoryLogsTable extends Command
{
    use ConfirmableTrait;

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'ones:big-small-merge-three-stage:one-merge-inventory-logs';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '23年~24年数据合并到 v2_warehouse_inventory_logs 表，23年以前数据复制到v2_warehouse_inventory_log_histories表';

    /**
     * Create a new command instance.
     *
     * @return void
     */
    public function __construct()
    {
        parent::__construct();
    }

    /**
     * Execute the console command.
     *
     * @return void
     */
    public function handle()
    {
        // 生产环境时会进行确认询问
        if (!$this->confirmToProceed()) {
            return;
        }

        $allStartTime = microtime(true);
        DB::beginTransaction();
        try {
            // 解除超时限制
            DB::statement("set statement_timeout=0;");

            //23年~24年数据复制到v2_warehouse_inventory_logs。二阶段已经把24年所有数据复制了过来
            list($oldCount, $v2Count) = $this->copyInventoryLogs('v2_warehouse_inventory_logs', "created_at >= '2023-01-01 00:00:00' AND created_at < '2024-01-01 00:00:00'");
            if ($oldCount->totalcount == $v2Count->totalcount) {
                $this->info('warehouse_inventory_logs 合并 success，before:' . $oldCount->totalcount . ' - after:' . $v2Count->totalcount);
            } else {
                $this->error('warehouse_inventory_logs 合并 fail:' . $oldCount->totalcount . ' - after:' . $v2Count->totalcount, 'error');
            }

            list($bulkOldCount, $v2BulkCount) = $this->copyBulkInventoryLos('v2_warehouse_inventory_logs', "created_at >= '2023-01-01 00:00:00' AND created_at < '2024-01-01 00:00:00'");
            if ($bulkOldCount->totalcount == $v2BulkCount->totalcount) {
                $this->info('warehouse_inventory_logs 合并 success，before:' . $bulkOldCount->totalcount . ' - after:' . $v2BulkCount->totalcount);
            } else {
                $this->error('warehouse_inventory_logs 合并 fail:' . $bulkOldCount->totalcount . ' - after:' . $v2BulkCount->totalcount, 'error');
            }

            // < 23年以前数据复制到v2_warehouse_inventory_log_histories
            list($oldCount, $v2Count) = $this->copyInventoryLogs('v2_warehouse_inventory_log_histories', "created_at < '2023-01-01 00:00:00'");
            if ($oldCount->totalcount == $v2Count->totalcount) {
                $this->info('warehouse_inventory_log_histories 合并 success，before:' . $oldCount->totalcount . ' - after:' . $v2Count->totalcount);
            } else {
                $this->error('warehouse_inventory_log_histories 合并 fail:' . $oldCount->totalcount . ' - after:' . $v2Count->totalcount, 'error');
            }

            list($bulkOldCount, $v2BulkCount) = $this->copyBulkInventoryLos('v2_warehouse_inventory_log_histories', "created_at < '2023-01-01 00:00:00'");
            if ($bulkOldCount->totalcount == $v2BulkCount->totalcount) {
                $this->info('warehouse_inventory_log_histories 合并 success，before:' . $bulkOldCount->totalcount . ' - after:' . $v2BulkCount->totalcount);
            } else {
                $this->error('warehouse_inventory_log_histories 合并 fail:' . $bulkOldCount->totalcount . ' - after:' . $v2BulkCount->totalcount, 'error');
            }

            DB::commit();

            $this->info('总执行时间:' . number_format((microtime(true) - $allStartTime) * 1000, 2) . 'ms');
        } catch (\Throwable $th) {
            DB::rollBack();
            $this->error('something error:' . $th->getMessage(), 'error');
        }
    }

    /**
     * @param $toTable
     * @param $whereRawSql
     * @return array
     */
    public function copyInventoryLogs($toTable, $whereRawSql): array
    {
        $oldCount = DB::selectOne("
                SELECT COUNT(*) AS totalcount FROM v1_warehouse_inventory_logs where {$whereRawSql};
            ");

        // 合并小包表
        DB::statement(<<<EOF
                INSERT INTO {$toTable} (
                    id,
                    data_type,
                    logable_type, logable_id, event,
                    meta, warehouse_id, change_method,
                    add_quantity, deduce_quantity, before_quantity, after_quantity,
                    commodity_id, commodity_name, commodity_barcode,
                    container_id, container,
                    order_id, order_no, entry_id, entry_no,
                    user_id, order_type,
                    request_id, remark,
                    storage_area_old, total_quantity, before_maxcount, after_maxcount, storage_area,
                    deleted_at, created_at, updated_at
                )
                SELECT
                    id,
                    'commodity' AS data_type,
                    NULL as logable_type, NULL as logable_id, NULL as event,
                    NULL as meta, warehouse_id, change_method,
                    add_quantity, deduce_quantity, before_quantity, after_quantity,
                    commodity_id, NULL as commodity_name, NULL as commodity_barcode,
                    container_id, NULL as container,
                    NULL as order_id, NULL as order_no, NULL as entry_id, NULL as entry_no,
                    user_id, NULL as order_type,
                    request_id, remark,
                    storage_area_old, total_quantity, before_maxcount, after_maxcount, storage_area,
                    NULL as deleted_at, created_at, updated_at
                FROM v1_warehouse_inventory_logs  WHERE  {$whereRawSql};
            EOF
        );

        // 检查小包总数是否一致
        $v2Count = DB::selectOne("
                SELECT COUNT(*) AS totalcount FROM v2_warehouse_inventory_logs WHERE data_type = 'commodity' and {$whereRawSql};
            ");
        return [$oldCount, $v2Count];
    }

    /**
     * @param $toTable
     * @param $whereRawSql
     * @return array
     */
    public function copyBulkInventoryLos($toTable, $whereRawSql): array
    {
        // 查询大宗表总数
        $bulkOldCount = DB::selectOne("
                SELECT COUNT(*) AS totalcount FROM  v1_bulk_warehouse_inventory_logs where {$whereRawSql};
            ");

        // 合并大宗表
        DB::statement(<<<EOF
                INSERT INTO {$toTable} (
                    id,
                    data_type,
                    logable_type, logable_id, event,
                    meta, warehouse_id, change_method,
                    add_quantity, deduce_quantity, before_quantity, after_quantity,
                    commodity_id, commodity_name, commodity_barcode,
                    container_id, container,
                    order_id, order_no, entry_id, entry_no,
                    user_id, order_type,
                    request_id, remark,
                    storage_area_old, total_quantity, before_maxcount, after_maxcount, storage_area,
                    deleted_at, created_at, updated_at
                )
                SELECT
                    CASE WHEN id < 10000000 THEN id+2600000 ELSE id END,
                    'bulk_commodity' AS data_type,
                    logable_type, logable_id, event,
                    meta, warehouse_id, change_method,
                    add_quantity, deduce_quantity, before_quantity, after_quantity,
                    commodity_id, commodity_name, commodity_barcode,
                    container_id, container,
                    order_id, order_no, entry_id, entry_no,
                    user_id, order_type,
                    request_id, NULL as remark,
                    NULL as storage_area_old, NULL as total_quantity, NULL as before_maxcount, NULL as after_maxcount, NULL as storage_area,
                    CAST(NULL AS TIMESTAMP) as deleted_at, created_at, updated_at
                FROM  v1_bulk_warehouse_inventory_logs WHERE {$whereRawSql};
                EOF
        );

        // 检查大宗总数是否一致
        $v2BulkCount = DB::selectOne("
                SELECT COUNT(*) AS totalcount FROM v2_warehouse_inventory_logs WHERE data_type = 'bulk_commodity' AND {$whereRawSql};
            ");
        return [$bulkOldCount, $v2BulkCount];
    }


}
