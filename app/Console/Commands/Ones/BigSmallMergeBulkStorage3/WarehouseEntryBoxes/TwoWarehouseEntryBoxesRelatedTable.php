<?php

namespace App\Console\Commands\Ones\BigSmallMergeBulkStorage3\WarehouseEntryBoxes;

use App\Helper;
use Illuminate\Console\Command;
use Illuminate\Console\ConfirmableTrait;
use Illuminate\Support\Facades\DB;

/**
 *  此脚本更新大宗头程boxes表id有冲突的关联数据
 *  此脚本为处理大宗头程boxes合并冲突数据处理脚本第二个脚本
 */
class TwoWarehouseEntryBoxesRelatedTable extends Command
{
    use ConfirmableTrait;

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'ones:big-small-merge-three-stage:two-warehouse-entry-boxes-related-table {--rollback=0}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '更新大宗头程boxes关联表的id';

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
        $tables = [
            'tmp_new_warehouse_entry_boxes',
            'warehouse_entry_box_items',
            'charge_details',
            'audits_2024',
            'audits_2023',
        ];

        $progressBar = $this->output->createProgressBar(count($tables));
        $progressBar->start();

        DB::beginTransaction();
        try {
            // 删除外键约束
            DB::statement("
                ALTER TABLE warehouse_entry_box_items
                DROP CONSTRAINT IF EXISTS warehouse_entry_box_items_box_id_foreign;
            ");
            DB::statement("
                ALTER TABLE bulk_warehouse_entry_box_items
                DROP CONSTRAINT IF EXISTS bulk_warehouse_entry_box_items_box_id_foreign;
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

            $this->info('成功:' . json_encode($success, JSON_PRETTY_PRINT));
            if (count($fail) > 0) {
                $this->error('失败:' . json_encode($fail, JSON_PRETTY_PRINT), 'error');
            }
            $this->info('处理时间:' . number_format((microtime(true) - $allStartTime) * 1000, 2) . 'ms');
        } catch (\Throwable $th) {
            DB::rollBack();
            $this->error('something error:' . $th->getMessage(), 'error');
        }
    }

    private function updateTable(string $tableName)
    {
        $startTime = microtime(true);

        $updateSql = '';
        $totalCountSql = '';
        switch ($tableName) {
            case 'tmp_new_warehouse_entry_boxes':
                // 关联字段：
                // handleable_id
                // handleable_type:App\\WarehouseEntryBox
                $totalCountSql = "
                    SELECT COUNT(*) AS totalcount FROM tmp_new_warehouse_entry_boxes
                        WHERE id IN (select id from tmp_warehouse_entry_boxes_intersect_bulk);
                ";

                $updateSql = "
                    UPDATE tmp_new_warehouse_entry_boxes
                    SET id = b.new_id
                    FROM tmp_warehouse_entry_boxes_intersect_bulk AS b
                    WHERE tmp_new_warehouse_entry_boxes.id = b.id;
                ";
                break;
            case 'charge_details':
                // 关联字段：
                // chargeable_id
                // chargeable_type:App\\WarehouseEntryBox
                $totalCountSql = "
                    SELECT COUNT(*) AS totalcount FROM charge_details
                        WHERE chargeable_type = 'App\WarehouseEntryBox'
                        AND chargeable_id IN (select id from tmp_warehouse_entry_boxes_intersect_bulk);
                ";

                $updateSql = "
                    UPDATE charge_details
                    SET chargeable_id = b.new_id
                    FROM tmp_warehouse_entry_boxes_intersect_bulk AS b
                    WHERE charge_details.chargeable_id = b.id
                    AND charge_details.chargeable_type = 'App\WarehouseEntryBox';
                ";
                break;
            case 'audits_2024':
            case 'audits_2023':
                // 关联字段：
                // auditable_id
                // auditable_type:App\\WarehouseEntryBox
                $totalCountSql = "
                    SELECT COUNT(*) AS totalcount FROM {$tableName}
                        WHERE auditable_type = 'App\WarehouseEntryBox'
                        AND auditable_id IN (SELECT id::text from tmp_warehouse_entry_boxes_intersect_bulk);
                ";

                $updateSql = "
                    UPDATE {$tableName}
                    SET auditable_id = b.new_id::text
                    FROM tmp_warehouse_entry_boxes_intersect_bulk AS b
                    WHERE {$tableName}.auditable_id = b.id::text
                    AND {$tableName}.auditable_type = 'App\WarehouseEntryBox';
                ";
                break;
            case 'warehouse_entry_box_items':
                // 关联字段：
                // box_id
                $totalCountSql = "
                    SELECT COUNT(*) AS totalcount FROM {$tableName}
                        WHERE box_id IN (select id from tmp_warehouse_entry_boxes_intersect_bulk);
                ";

                $updateSql = "
                    UPDATE {$tableName}
                    SET box_id = b.new_id
                    FROM tmp_warehouse_entry_boxes_intersect_bulk AS b
                    WHERE {$tableName}.box_id = b.id;
                ";
                break;
        }

        $this->info('开始 update:' . $tableName);
        $this->line(' 查询原表总记录 sql:' . $totalCountSql);
        $before = DB::selectOne($totalCountSql);
        $this->info($tableName . ' 更新前总数:' . $before->totalcount);
        $this->line('更新sql:' . $updateSql);
        DB::update($updateSql);
        $after = DB::selectOne($totalCountSql);
        $this->info($tableName . ' 更新后:' . $after->totalcount);
        $this->info('完成更新:' . $tableName);
        $this->info('处理时间:' . number_format((microtime(true) - $startTime) * 1000, 2) . 'ms');

        return [$before->totalcount, $after->totalcount];
    }

    private function rollbackTable(string $tableName)
    {
        $startTime = microtime(true);

        $rollbackSql = '';
        $totalCountSql = '';
        switch ($tableName) {
            case 'tmp_new_warehouse_entry_boxes':
                // 关联字段：
                // handleable_id
                // handleable_type:App\\WarehouseEntryBox
                $totalCountSql = "
                    SELECT COUNT(*) AS totalcount FROM tmp_new_warehouse_entry_boxes
                        WHERE id IN (select new_id from tmp_warehouse_entry_boxes_intersect_bulk);
                ";

                $rollbackSql = "
                    UPDATE tmp_new_warehouse_entry_boxes
                    SET id = b.id
                    FROM tmp_warehouse_entry_boxes_intersect_bulk AS b
                    WHERE tmp_new_warehouse_entry_boxes.id = b.new_id;
                ";
                break;
            case 'charge_details':
                // 关联字段：
                // chargeable_id
                // chargeable_type:App\\WarehouseEntryBox
                $totalCountSql = "
                    SELECT COUNT(*) AS totalcount FROM charge_details
                        WHERE chargeable_type = 'App\WarehouseEntryBox'
                        AND chargeable_id IN (select new_id from tmp_warehouse_entry_boxes_intersect_bulk);
                ";

                $rollbackSql = "
                    UPDATE charge_details
                    SET chargeable_id = b.id
                    FROM tmp_warehouse_entry_boxes_intersect_bulk AS b
                    WHERE charge_details.chargeable_id = b.new_id
                    AND charge_details.chargeable_type = 'App\WarehouseEntryBox';
                ";
                break;
            case 'audits_2024':
            case 'audits_2023':
                // 关联字段：
                // auditable_id
                // auditable_type:App\\BulkWarehouseEntry
                $totalCountSql = "
                    SELECT COUNT(*) AS totalcount FROM {$tableName}
                        WHERE auditable_type = 'App\WarehouseEntryBox'
                        AND auditable_id IN (SELECT new_id::text from tmp_warehouse_entry_boxes_intersect_bulk);
                ";

                $rollbackSql = "
                    UPDATE {$tableName}
                    SET auditable_id = b.id::text
                    FROM tmp_warehouse_entry_boxes_intersect_bulk AS b
                    WHERE {$tableName}.auditable_id = b.new_id::text
                    AND {$tableName}.auditable_type = 'App\WarehouseEntryBox';
                ";
                break;
            case 'warehouse_entry_box_items':
                // 关联字段：
                // box_id
                $totalCountSql = "
                    SELECT COUNT(*) AS totalcount FROM {$tableName}
                        WHERE box_id IN (select new_id from tmp_warehouse_entries_intersect_bulk);
                ";

                $updateSql = "
                    UPDATE {$tableName}
                    SET box_id = b.id
                    FROM tmp_warehouse_entry_boxes_intersect_bulk AS b
                    WHERE {$tableName}.box_id = b.id;
                ";
                break;
        }

        $this->info('开始 rollback:' . $tableName);
        $this->line('查询原表总记录 sql:' . $totalCountSql);
        $before = DB::selectOne($totalCountSql);
        $this->info($tableName . ' 更新前总数:' . $before->totalcount);
        $this->line('rollback sql:' . $rollbackSql);
        DB::update($rollbackSql);
        $after = DB::selectOne($totalCountSql);
        $this->info($tableName . ' 更新后:' . $after->totalcount);
        $this->info('完成 rollback:' . $tableName);
        $this->info('处理时间:' . number_format((microtime(true) - $startTime) * 1000, 2) . 'ms');

        return [$before->totalcount, $after->totalcount];
    }
}
