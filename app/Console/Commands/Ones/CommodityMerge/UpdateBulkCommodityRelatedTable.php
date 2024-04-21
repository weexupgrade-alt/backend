<?php

namespace App\Console\Commands\Ones\CommodityMerge;

use App\Helper;
use Illuminate\Console\Command;
use Illuminate\Console\ConfirmableTrait;
use Illuminate\Support\Facades\DB;

class UpdateBulkCommodityRelatedTable extends Command
{
    use ConfirmableTrait;

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'ones:commodity-merge:update-bulkCommodity-related-table {--rollback=0}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '更新大宗产品关联表的id';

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
        if (! $this->confirmToProceed()) {
            return;
        }

        $allStartTime = microtime(true);
        $tables = [
            'tmp_new_bulk_commodities',
            'warehouse_handle_items',
            'bulk_outbound_order_delivery_box_items',
            'bulk_outbound_order_delivery_temp_items',
            'bulk_outbound_order_delivery_temp_boxes',
            'bulk_storage_box_items',
            'bulk_commodity_discards',
            'bulk_commodity_warehouses',
            'bulk_outbound_order_delivery_items',
            'bulk_warehouse_entry_box_items',
            'bulk_warehouses_put_commodity_batch',
            'return_plan_entry_box_items',
            'warehouse_storage_tasks',
            'bulk_warehouse_inventory_logs',
            'bulk_warehouse_inventory_logs_meta', // 更新 meta 字段
            'charge_details',
            // 审计表量比较大先待定
            'audits_2024',
            // 'audits_2023',
        ];

        $progressBar = $this->output->createProgressBar(count($tables));
        $progressBar->start();

        DB::beginTransaction();
        try {
            // 删除外键约束
            DB::statement("
                ALTER TABLE bulk_outbound_order_delivery_box_items
                DROP CONSTRAINT IF EXISTS bulk_outbound_order_delivery_box_items_commodity_id_foreign;
            ");
            DB::statement("
                ALTER TABLE bulk_outbound_order_delivery_items
                DROP CONSTRAINT IF EXISTS  bulk_outbound_order_delivery_items_commodity_id_foreign;
            ");
            DB::statement("
                ALTER TABLE return_plan_entry_box_items
                DROP CONSTRAINT IF EXISTS  return_plan_entry_box_items_commodity_id_foreign;
            ");
            DB::statement("
                ALTER TABLE bulk_warehouse_entry_box_items
                DROP CONSTRAINT IF EXISTS  bulk_warehouse_entry_box_items_commodity_id_foreign;
            ");

            // 解除超时限制
            DB::statement("set statement_timeout=0;");

            $success = [];
            $fail = [];
            foreach ($tables as $tableName) {
                if (1 == (int)$this->option('rollback')) {
                    // 回滚
                    [$before, $after] = $this->rollbackTable($tableName);
                } else {
                    // 更新
                    [$before, $after] = $this->updateTable($tableName);
                }

                $result = [
                    'tableName' => $tableName,
                    'before' => $before,
                    'after' => $after,
                ];

                if (0 != $before && $after > 0) {
                    // 失败
                    $fail[] = $result;
                } else {
                    // 成功
                    $success[] = $result;
                }

                $progressBar->advance();
            }

            DB::commit();

            $this->handelMsg('success:' . json_encode($success, JSON_PRETTY_PRINT));
            $this->handelMsg('fail:' . json_encode($fail, JSON_PRETTY_PRINT), 'error');
            $this->handelMsg('all total time:' . number_format((microtime(true) - $allStartTime) * 1000, 2) . 'ms');
        } catch (\Throwable $th) {
            DB::rollBack();
            $this->handelMsg('something error:' . $th->getMessage(), 'error');
        }
    }

    private function updateTable(string $tableName)
    {
        $startTime = microtime(true);

        $updateSql = '';
        $totalCountSql = '';
        switch ($tableName) {
            case 'tmp_new_bulk_commodities':
                // 关联字段：
                // handleable_id
                // handleable_type:App\\BulkCommodity
                $totalCountSql = "
                    SELECT COUNT(*) AS totalcount FROM tmp_new_bulk_commodities
                        WHERE id IN (select id from tmp_commodities_intersect_bulk_commodities);
                ";

                $updateSql = "
                    UPDATE tmp_new_bulk_commodities
                    SET id = b.new_id
                    FROM tmp_commodities_intersect_bulk_commodities AS b
                    WHERE tmp_new_bulk_commodities.id = b.id;
                ";
                break;
            case 'warehouse_handle_items':
                // 关联字段：
                // handleable_id
                // handleable_type:App\\BulkCommodity
                $totalCountSql = "
                    SELECT COUNT(*) AS totalcount FROM warehouse_handle_items
                        WHERE handleable_type = 'App\BulkCommodity'
                        AND handleable_id IN (select id from tmp_commodities_intersect_bulk_commodities);
                ";

                $updateSql = "
                    UPDATE warehouse_handle_items
                    SET handleable_id = b.new_id
                    FROM tmp_commodities_intersect_bulk_commodities AS b
                    WHERE warehouse_handle_items.handleable_id = b.id
                    AND warehouse_handle_items.handleable_type = 'App\BulkCommodity';
                ";
                break;
            case 'charge_details':
                // 关联字段：
                // chargeable_id
                // chargeable_type:App\\BulkCommodity
                $totalCountSql = "
                    SELECT COUNT(*) AS totalcount FROM charge_details
                        WHERE chargeable_type = 'App\BulkCommodity'
                        AND chargeable_id IN (select id from tmp_commodities_intersect_bulk_commodities);
                ";

                $updateSql = "
                    UPDATE charge_details
                    SET chargeable_id = b.new_id
                    FROM tmp_commodities_intersect_bulk_commodities AS b
                    WHERE charge_details.chargeable_id = b.id
                    AND charge_details.chargeable_type = 'App\BulkCommodity';
                ";
                break;
            case 'warehouse_storage_tasks':
                // 关联字段：
                // commodity_id
                // source_type=bulk_commodity_change_type
                $totalCountSql = "
                    SELECT COUNT(*) AS totalcount FROM {$tableName}
                        WHERE source_type = 'bulk_commodity_change_type'
                        AND commodity_id IN (select id from tmp_commodities_intersect_bulk_commodities);
                ";

                $updateSql = "
                    UPDATE {$tableName}
                    SET commodity_id = b.new_id
                    FROM tmp_commodities_intersect_bulk_commodities AS b
                    WHERE {$tableName}.commodity_id = b.id
                    AND {$tableName}.source_type = 'bulk_commodity_change_type';
                ";
                break;
            case 'audits_2024':
            case 'audits_2023':
                // 关联字段：
                // auditable_id
                // auditable_type:App\\BulkCommodity
                $totalCountSql = "
                    SELECT COUNT(*) AS totalcount FROM {$tableName}
                        WHERE auditable_type = 'App\BulkCommodity'
                        AND auditable_id IN (SELECT id::text from tmp_commodities_intersect_bulk_commodities);
                ";

                $updateSql = "
                    UPDATE {$tableName}
                    SET auditable_id = b.new_id::text
                    FROM tmp_commodities_intersect_bulk_commodities AS b
                    WHERE {$tableName}.auditable_id = b.id::text
                    AND {$tableName}.auditable_type = 'App\BulkCommodity';
                ";
                break;
            case 'bulk_warehouse_inventory_logs_meta':
                // 关联字段：
                // json: app/Services/Inventory/Logger/CommodityLogBuilder.php:54
                // meta->commodity_id
                $totalCountSql = "
                    SELECT COUNT(*) AS totalcount FROM bulk_warehouse_inventory_logs
                        WHERE meta->>'commodity_id' IN (select id::text from tmp_commodities_intersect_bulk_commodities);
                ";

                $updateSql = "
                    UPDATE bulk_warehouse_inventory_logs
                    SET meta = jsonb_set(meta, '{commodity_id}', to_jsonb(b.new_id))
                    FROM tmp_commodities_intersect_bulk_commodities AS b
                    WHERE bulk_warehouse_inventory_logs.meta->>'commodity_id' = b.id::text;
                ";
                break;
            case 'bulk_outbound_order_delivery_items':
            case 'bulk_outbound_order_delivery_box_items':
            case 'bulk_outbound_order_delivery_temp_items':
            case 'bulk_outbound_order_delivery_temp_boxes':
            case 'bulk_commodity_discards':
            case 'bulk_commodity_warehouses':
            case 'bulk_warehouse_entry_box_items':
            case 'bulk_warehouses_put_commodity_batch':
            case 'return_plan_entry_box_items':
            case 'bulk_storage_box_items':
            case 'bulk_warehouse_inventory_logs':
                // 关联字段：
                // commodity_id
                // bulk_storage_box_items 虽然有 commodity_type，但是所有类型的值都是 App\BulkCommodity，所以忽略这个字段
                $totalCountSql = "
                    SELECT COUNT(*) AS totalcount FROM {$tableName}
                        WHERE commodity_id IN (select id from tmp_commodities_intersect_bulk_commodities);
                ";

                $updateSql = "
                    UPDATE {$tableName}
                    SET commodity_id = b.new_id
                    FROM tmp_commodities_intersect_bulk_commodities AS b
                    WHERE {$tableName}.commodity_id = b.id;
                ";
                break;
        }

        $this->handelMsg('start update:' . $tableName);
        $this->handelMsg('select totalCount sql:' . $totalCountSql);
        $before = DB::selectOne($totalCountSql);
        $this->handelMsg($tableName . ' before update:' . $before->totalcount);
        $this->handelMsg('update sql:' . $updateSql);
        DB::update($updateSql);
        $after = DB::selectOne($totalCountSql);
        $this->handelMsg($tableName . ' after update:' . $after->totalcount);
        $this->handelMsg('complete update:' . $tableName);
        $this->handelMsg('total time:' . number_format((microtime(true) - $startTime) * 1000, 2) . 'ms');

        return [$before->totalcount, $after->totalcount];
    }

    private function rollbackTable(string $tableName)
    {
        $startTime = microtime(true);

        $rollbackSql = '';
        $totalCountSql = '';
        switch ($tableName) {
            case 'tmp_new_bulk_commodities':
                // 关联字段：
                // handleable_id
                // handleable_type:App\\BulkCommodity
                $totalCountSql = "
                    SELECT COUNT(*) AS totalcount FROM tmp_new_bulk_commodities
                        WHERE id IN (select new_id from tmp_commodities_intersect_bulk_commodities);
                ";

                $rollbackSql = "
                    UPDATE tmp_new_bulk_commodities
                    SET id = b.id
                    FROM tmp_commodities_intersect_bulk_commodities AS b
                    WHERE tmp_new_bulk_commodities.id = b.new_id;
                ";
                break;
            case 'warehouse_handle_items':
                // 关联字段：
                // handleable_id
                // handleable_type:App\\BulkCommodity
                $totalCountSql = "
                    SELECT COUNT(*) AS totalcount FROM warehouse_handle_items
                        WHERE handleable_type = 'App\BulkCommodity'
                        AND handleable_id IN (select new_id from tmp_commodities_intersect_bulk_commodities);
                ";

                $rollbackSql = "
                    UPDATE warehouse_handle_items
                    SET handleable_id = b.id
                    FROM tmp_commodities_intersect_bulk_commodities AS b
                    WHERE warehouse_handle_items.handleable_id = b.new_id
                    AND warehouse_handle_items.handleable_type = 'App\BulkCommodity';
                ";
                break;
            case 'charge_details':
                // 关联字段：
                // chargeable_id
                // chargeable_type:App\\BulkCommodity
                $totalCountSql = "
                    SELECT COUNT(*) AS totalcount FROM charge_details
                        WHERE chargeable_type = 'App\BulkCommodity'
                        AND chargeable_id IN (select new_id from tmp_commodities_intersect_bulk_commodities);
                ";

                $rollbackSql = "
                    UPDATE charge_details
                    SET chargeable_id = b.id
                    FROM tmp_commodities_intersect_bulk_commodities AS b
                    WHERE charge_details.chargeable_id = b.new_id
                    AND charge_details.chargeable_type = 'App\BulkCommodity';
                ";
                break;
            case 'warehouse_storage_tasks':
                // 关联字段：
                // commodity_id
                // source_type=bulk_commodity_change_type
                $totalCountSql = "
                    SELECT COUNT(*) AS totalcount FROM {$tableName}
                        WHERE source_type = 'bulk_commodity_change_type'
                        AND commodity_id IN (select new_id from tmp_commodities_intersect_bulk_commodities);
                ";

                $rollbackSql = "
                    UPDATE {$tableName}
                    SET commodity_id = b.id
                    FROM tmp_commodities_intersect_bulk_commodities AS b
                    WHERE {$tableName}.commodity_id = b.new_id
                    AND {$tableName}.source_type = 'bulk_commodity_change_type';
                ";
                break;
            case 'audits_2024':
            case 'audits_2023':
                // 关联字段：
                // auditable_id
                // auditable_type:App\\BulkCommodity
                $totalCountSql = "
                    SELECT COUNT(*) AS totalcount FROM {$tableName}
                        WHERE auditable_type = 'App\BulkCommodity'
                        AND auditable_id IN (SELECT new_id::text from tmp_commodities_intersect_bulk_commodities);
                ";

                $rollbackSql = "
                    UPDATE {$tableName}
                    SET auditable_id = b.id::text
                    FROM tmp_commodities_intersect_bulk_commodities AS b
                    WHERE {$tableName}.auditable_id = b.new_id::text
                    AND {$tableName}.auditable_type = 'App\BulkCommodity';
                ";
                break;
            case 'bulk_warehouse_inventory_logs_meta':
                // 关联字段：
                // json: app/Services/Inventory/Logger/CommodityLogBuilder.php:54
                // meta->commodity_id
                $totalCountSql = "
                    SELECT COUNT(*) AS totalcount FROM bulk_warehouse_inventory_logs
                        WHERE meta->>'commodity_id' IN (select new_id::text from tmp_commodities_intersect_bulk_commodities);
                ";

                $rollbackSql = "
                    UPDATE bulk_warehouse_inventory_logs
                    SET meta = jsonb_set(meta, '{commodity_id}', to_jsonb(b.id))
                    FROM tmp_commodities_intersect_bulk_commodities AS b
                    WHERE bulk_warehouse_inventory_logs.meta->>'commodity_id' = b.new_id::text;
                ";
                break;
            case 'bulk_outbound_order_delivery_items':
            case 'bulk_outbound_order_delivery_box_items':
            case 'bulk_outbound_order_delivery_temp_items':
            case 'bulk_outbound_order_delivery_temp_boxes':
            case 'bulk_commodity_discards':
            case 'bulk_commodity_warehouses':
            case 'bulk_warehouse_entry_box_items':
            case 'bulk_warehouses_put_commodity_batch':
            case 'return_plan_entry_box_items':
            case 'bulk_storage_box_items':
            case 'bulk_warehouse_inventory_logs':
                // 关联字段：
                // commodity_id
                // bulk_storage_box_items 虽然有 commodity_type，但是所有类型的值都是 App\BulkCommodity，所以忽略这个字段
                $totalCountSql = "
                    SELECT COUNT(*) AS totalcount FROM {$tableName}
                        WHERE commodity_id IN (select new_id from tmp_commodities_intersect_bulk_commodities);
                ";

                $rollbackSql = "
                    UPDATE {$tableName}
                    SET commodity_id = b.id
                    FROM tmp_commodities_intersect_bulk_commodities AS b
                    WHERE {$tableName}.commodity_id = b.new_id;
                ";
                break;
        }

        $this->handelMsg('start rollback:' . $tableName);
        $this->handelMsg('select totalCount sql:' . $totalCountSql);
        $before = DB::selectOne($totalCountSql);
        $this->handelMsg($tableName . ' before update:' . $before->totalcount);
        $this->handelMsg('rollback sql:' . $rollbackSql);
        DB::update($rollbackSql);
        $after = DB::selectOne($totalCountSql);
        $this->handelMsg($tableName . ' after rollback:' . $after->totalcount);
        $this->handelMsg('complete rollback:' . $tableName);
        $this->handelMsg('total time:' . number_format((microtime(true) - $startTime) * 1000, 2) . 'ms');

        return [$before->totalcount, $after->totalcount];
    }

    private function handelMsg(string $msg, string $type = 'info')
    {
        if ('info' == $type) {
            $this->info($msg);
        } else {
            $this->error($msg);
        }

        if (1 == (int)$this->option('rollback')) {
            Helper::WriteLog('rollback-bulkCommodity-related-table', $msg);
        } else {
            Helper::WriteLog('update-bulkCommodity-related-table', $msg);
        }
    }
}
