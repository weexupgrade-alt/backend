<?php

namespace App\Console\Commands\Ones\BigSmallMergeBulkStorage3\WarehouseEntryBoxes;

use App\Helper;
use Illuminate\Console\Command;
use Illuminate\Console\ConfirmableTrait;
use Illuminate\Support\Facades\DB;

/**
 * 此脚本合并小包和大宗头程表数据到新表
 * 此脚本为处理大宗头程合并冲突数据处理脚本第三个脚本
 */
class ThreeMergeWarehouseEntryBoxesTable extends Command
{
    use ConfirmableTrait;

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'ones:big-small-merge-three-stage:three-merge-warehouse-entry-boxes-table {--rollback=0}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '合并到 v2_warehouse_entry_boxes 表';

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

        // 回滚，清空新表，生产环境请谨慎执行
        if (1 == (int)$this->option('rollback')) {
            // 删除外键约束
            DB::statement("
                ALTER TABLE bulk_warehouse_entry_box_items
                DROP CONSTRAINT IF EXISTS bulk_warehouse_entry_box_items_box_id_foreign;
            ");
            DB::statement("
                ALTER TABLE warehouse_entry_box_items
                DROP CONSTRAINT IF EXISTS warehouse_entry_box_items_box_id_foreign;
            ");

            // 清空表
            DB::statement("TRUNCATE TABLE v2_warehouse_entry_boxes CONTINUE IDENTITY RESTRICT;");
            $this->info('v2_warehouse_entry_boxes 数据清除完成');
            return;
        }

        $allStartTime = microtime(true);
        DB::beginTransaction();
        try {
            // 查询小包头程boxes表总数
            $oldCount = DB::selectOne("
                SELECT COUNT(*) AS totalcount FROM tmp_new_warehouse_entry_boxes;
            ");

            // 合并小包头程boxes表
            DB::statement(<<<EOF
                INSERT INTO v2_warehouse_entry_boxes (
                    id,
                    data_type,
                    "boxId",
                    "entry_id",
                    "state",
                    created_at,
                    updated_at
                )
                SELECT
                    id,
                    'commodity' AS data_type,
                    "boxId",
                    "entry_id",
                    "state",
                    created_at,
                    updated_at
                FROM tmp_new_warehouse_entry_boxes;
            EOF);

            // 检查小包头程总数是否一致
            $v2Count = DB::selectOne("
                SELECT COUNT(*) AS totalcount FROM v2_warehouse_entry_boxes WHERE data_type = 'commodity';
            ");
            if ($oldCount->totalcount == $v2Count->totalcount) {
                $this->info('warehouse_entry_boxes 合并 success，before:' . $oldCount->totalcount . ' - after:' . $v2Count->totalcount);
            } else {
                $this->error('warehouse_entry_boxes 合并 fail:' . $oldCount->totalcount . ' - after:' . $v2Count->totalcount, 'error');
            }

            // 查询大宗头程boxes表总数
            $bulkOldCount = DB::selectOne("
                SELECT COUNT(*) AS totalcount FROM  tmp_new_bulk_warehouse_entry_boxes;
            ");

            // 合并大宗头程boxes表
            DB::statement(<<<EOF
                INSERT INTO v2_warehouse_entry_boxes (
                    id,
                    data_type,
                    "boxId",
                    "entry_id",
                    "state",
                    "order_id",
                    created_at,
                    updated_at
                )
                SELECT
                    id,
                    'bulk_commodity' AS data_type,
                    "boxId",
                    "entry_id",
                    "state",
                    "order_id",
                    created_at,
                    updated_at
                FROM  tmp_new_bulk_warehouse_entry_boxes;
                EOF
            );

            // 检查大宗商品总数是否一致
            $v2BulkCount = DB::selectOne("
                SELECT COUNT(*) AS totalcount FROM v2_warehouse_entry_boxes WHERE data_type = 'bulk_commodity';
            ");
            if ($bulkOldCount->totalcount == $v2BulkCount->totalcount) {
                $this->info('bulk_warehouse_entry_boxes 合并 success，before:' . $bulkOldCount->totalcount . ' - after:' . $v2BulkCount->totalcount);
            } else {
                $this->error('bulk_warehouse_entry_boxes 合并 fail:' . $bulkOldCount->totalcount . ' - after:' . $v2BulkCount->totalcount, 'error');
            }

            // 检查总数是否一致
            $v2TotalCount = DB::selectOne("
                SELECT COUNT(*) AS totalcount FROM v2_warehouse_entry_boxes;
            ");
            if (($oldCount->totalcount + $bulkOldCount->totalcount) == $v2TotalCount->totalcount) {
                $this->info('all 合并 success，before:' . $oldCount->totalcount + $bulkOldCount->totalcount . ' - after:' . $v2TotalCount->totalcount);
            } else {
                $this->error('all 合并 fail:' . $oldCount->totalcount + $bulkOldCount->totalcount . ' - after:' . $v2TotalCount->totalcount, 'error');
            }

            // 恢复外键约束
            // 所有数据处理完以后再添加约束
            DB::statement("
                ALTER TABLE bulk_warehouse_entry_box_items
                ADD CONSTRAINT bulk_warehouse_entry_box_items_box_id_foreign FOREIGN KEY (box_id)
                REFERENCES v2_warehouse_entry_boxes(id)
                ON DELETE SET NULL;
            ");
            DB::statement("
                ALTER TABLE warehouse_entry_box_items
                ADD CONSTRAINT warehouse_entry_box_items_box_id_foreign FOREIGN KEY (box_id)
                REFERENCES v2_warehouse_entry_boxes(id)
                ON DELETE SET NULL;
            ");
            DB::commit();

            $this->info('总执行时间:' . number_format((microtime(true) - $allStartTime) * 1000, 2) . 'ms');
        } catch (\Throwable $th) {
            DB::rollBack();
            $this->error('something error:' . $th->getMessage(), 'error');
        }
    }
}
