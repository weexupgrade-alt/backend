<?php

namespace App\Console\Commands\Ones\BigSmallMergeBulkStorage3\WarehouseEntryBoxItems;

use Illuminate\Console\Command;
use Illuminate\Console\ConfirmableTrait;
use Illuminate\Support\Facades\DB;

/**
 * 此脚本合并小包和大宗头程box_items表数据到新表
 * 此脚本为处理大宗头程box_items合并冲突数据处理脚本第三个脚本
 */
class ThreeMergeWarehouseEntryBoxItemsTable extends Command
{
    use ConfirmableTrait;

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'ones:big-small-merge-three-stage:three-merge-warehouse-entry-box-items-table {--rollback=0}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '合并到 v2_warehouse_entry_box_items 表';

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

        // 回滚，清空新表，生产环境请谨慎执行
        if (1 == (int)$this->option('rollback')) {
            // 清空表
            DB::statement("TRUNCATE TABLE v2_warehouse_entry_box_items CONTINUE IDENTITY RESTRICT;");
            $this->info('v2_warehouse_entry_box_items 数据清除完成');
            return;
        }

        $allStartTime = microtime(true);
        DB::beginTransaction();
        try {
            // 查询小包头程box_items表总数
            $oldCount = DB::selectOne("
                SELECT COUNT(*) AS totalcount FROM tmp_new_warehouse_entry_box_items;
            ");

            // 合并小包头程boxes表
            DB::statement(<<<EOF
                INSERT INTO v2_warehouse_entry_box_items (
                    id,
                    data_type,
                    "box_id",
                    "commodity_id",
                    "state",
                    "count",
                    "mounted_count",
                    "real_count",
                    "unqualified_count",
                    created_at,
                    updated_at
                )
                SELECT
                    id,
                    'commodity' AS data_type,
                    "box_id",
                    "commodity_id",
                    "state",
                    "count",
                    "mounted_count",
                    "real_count",
                    "unqualified_count",
                    created_at,
                    updated_at
                FROM tmp_new_warehouse_entry_box_items;
            EOF
            );

            // 检查小包头程总数是否一致
            $v2Count = DB::selectOne("
                SELECT COUNT(*) AS totalcount FROM v2_warehouse_entry_box_items WHERE data_type = 'commodity';
            ");
            if ($oldCount->totalcount == $v2Count->totalcount) {
                $this->info('warehouse_entry_box_items 合并 success，before:' . $oldCount->totalcount . ' - after:' . $v2Count->totalcount);
            } else {
                $this->error('warehouse_entry_box_items 合并 fail:' . $oldCount->totalcount . ' - after:' . $v2Count->totalcount, 'error');
            }

            // 查询大宗头程box_items表总数
            $bulkOldCount = DB::selectOne("
                SELECT COUNT(*) AS totalcount FROM  tmp_new_bulk_warehouse_entry_box_items;
            ");

            // 合并大宗头程box_items表
            DB::statement(<<<EOF
                INSERT INTO v2_warehouse_entry_box_items (
                    id,
                    data_type,
                    "box_id",
                    "commodity_id",
                    "state",
                    "count",
                    "mounted_count",
                    "real_count",
                    "put_on_at",
                    created_at,
                    updated_at
                )
                SELECT
                    id,
                    'bulk_commodity' AS data_type,
                    "box_id",
                    "commodity_id",
                    "state",
                    "count",
                    "mounted_count",
                    "real_count",
                    "put_on_at",
                    created_at,
                    updated_at
                FROM  tmp_new_bulk_warehouse_entry_box_items;
                EOF
            );

            // 检查大宗商品总数是否一致
            $v2BulkCount = DB::selectOne("
                SELECT COUNT(*) AS totalcount FROM v2_warehouse_entry_box_items WHERE data_type = 'bulk_commodity';
            ");
            if ($bulkOldCount->totalcount == $v2BulkCount->totalcount) {
                $this->info('bulk_warehouse_entry_box_items 合并 success，before:' . $bulkOldCount->totalcount . ' - after:' . $v2BulkCount->totalcount);
            } else {
                $this->error('bulk_warehouse_entry_box_items 合并 fail:' . $bulkOldCount->totalcount . ' - after:' . $v2BulkCount->totalcount, 'error');
            }

            // 检查总数是否一致
            $v2TotalCount = DB::selectOne("
                SELECT COUNT(*) AS totalcount FROM v2_warehouse_entry_box_items;
            ");
            if (($oldCount->totalcount + $bulkOldCount->totalcount) == $v2TotalCount->totalcount) {
                $this->info('all 合并 success，before:' . $oldCount->totalcount + $bulkOldCount->totalcount . ' - after:' . $v2TotalCount->totalcount);
            } else {
                $this->error('all 合并 fail:' . $oldCount->totalcount + $bulkOldCount->totalcount . ' - after:' . $v2TotalCount->totalcount, 'error');
            }

            DB::commit();

            $this->info('总执行时间:' . number_format((microtime(true) - $allStartTime) * 1000, 2) . 'ms');
        } catch (\Throwable $th) {
            DB::rollBack();
            $this->error('something error:' . $th->getMessage(), 'error');
        }
    }
}
