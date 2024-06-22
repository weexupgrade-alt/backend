<?php

namespace App\Console\Commands\Ones\BigSmallMergeBulkStorage3\WarehouseEntries;

use App\Helper;
use Illuminate\Console\Command;
use Illuminate\Console\ConfirmableTrait;
use Illuminate\Support\Facades\DB;

/**
 * 此脚本合并小包和大宗头程表数据到新表
 * 此脚本为处理大宗头程合并冲突数据处理脚本第三个脚本
 */
class ThreeMergeWarehouseEntriesTable extends Command
{
    use ConfirmableTrait;

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'ones:big-small-merge-three-stage:three-merge-warehouse-entry-table {--rollback=0}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '合并到 v2_warehouse_entries 表';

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
                ALTER TABLE bulk_warehouse_entry_boxes
                DROP CONSTRAINT IF EXISTS bulk_warehouse_entry_boxes_entry_id_foreign;
            ");
            DB::statement("
                ALTER TABLE warehouse_entry_boxes
                DROP CONSTRAINT IF EXISTS warehouse_entry_boxes_entry_id_foreign;
            ");

            // 清空表
            DB::statement("TRUNCATE TABLE v2_warehouse_entries CONTINUE IDENTITY RESTRICT;");
            $this->info('v2_warehouse_entries 数据清除完成');
            return;
        }

        $allStartTime = microtime(true);
        DB::beginTransaction();
        try {
            // 查询小包头程表总数
            $oldCount = DB::selectOne("
                SELECT COUNT(*) AS totalcount FROM tmp_new_warehouse_entries;
            ");

            // 合并小包头程表
            DB::statement(<<<EOF
                INSERT INTO v2_warehouse_entries (
                    id,
                    data_type,
                    "entryId",
                    "trackingNumber",
                    "selfDelivery",
                    "weight",
                    delivery,
                    "state",
                    "sender",
                    "address",
                    "zipCode",
                    "contact",
                    "remark",
                    "questionRemark",
                    "user_id",
                    "boxes_count",
                    "warehouse_id",
                    "commercial_invoice_url",
                    "packing_list_url",
                    "customs_file_url",
                    "entry_type",
                    "is_official_shipper",
                    "has_live_unloading_charge",
                    "container_standard",
                    "currency",
                    "item_count",
                    "item_mounted_count",
                    "item_real_count",
                    created_at,
                    updated_at,
                    deleted_at
                )
                SELECT
                    id,
                    'commodity' AS data_type,
                    "entryId",
                    "trackingNumber",
                    "selfDelivery",
                    "weight",
                    delivery,
                    "state",
                    "sender",
                    "address",
                    "zipCode",
                    "contact",
                    "remark",
                    "questionRemark",
                    "user_id",
                    "boxes_count",
                    "warehouse_id",
                    "commercial_invoice_url",
                    "packing_list_url",
                    "customs_file_url",
                    "entry_type",
                    "is_official_shipper",
                    "has_live_unloading_charge",
                    "container_standard",
                    "currency",
                    "item_count",
                    "item_mounted_count",
                    "item_real_count",
                    created_at,
                    updated_at,
                    deleted_at
                FROM tmp_new_warehouse_entries;
            EOF);

            // 检查小包头程总数是否一致
            $v2Count = DB::selectOne("
                SELECT COUNT(*) AS totalcount FROM v2_warehouse_entries WHERE data_type = 'commodity';
            ");
            if ($oldCount->totalcount == $v2Count->totalcount) {
                $this->info('warehouse_entries 合并 success，before:' . $oldCount->totalcount . ' - after:' . $v2Count->totalcount);
            } else {
                $this->error('warehouse_entries 合并 fail:' . $oldCount->totalcount . ' - after:' . $v2Count->totalcount, 'error');
            }

            // 查询大宗头程表总数
            $bulkOldCount = DB::selectOne("
                SELECT COUNT(*) AS totalcount FROM  tmp_new_bulk_warehouse_entries;
            ");

            // 合并大宗头程表
            DB::statement(<<<EOF
                INSERT INTO v2_warehouse_entries (
                    id,
                    data_type,
                    "entryId",
                    "trackingNumber",
                    "selfDelivery",
                    "weight",
                    delivery,
                    "state",
                    "sender",
                    "address",
                    "zipCode",
                    "contact",
                    "remark",
                    "questionRemark",
                    "user_id",
                    "boxes_count",
                    "warehouse_id",
                    "is_truck",
                    "is_transport",
                    "commercial_invoice_url",
                    "packing_list_url",
                    "customs_file_url",
                    "entry_type",
                    "is_official_shipper",
                    "has_live_unloading_charge",
                    "container_standard",
                    "currency",
                    "item_count",
                    "item_mounted_count",
                    "item_real_count",
                    "count_status",
                    "state_table",
                    "arrived_truck_count",
                    created_at,
                    updated_at,
                    deleted_at
                )
                SELECT
                    id,
                    'bulk_commodity' AS data_type,
                    "entryId",
                    "trackingNumber",
                    "selfDelivery",
                    "weight",
                    delivery,
                    "state",
                    "sender",
                    "address",
                    "zipCode",
                    "contact",
                    "remark",
                    "questionRemark",
                    "user_id",
                    "boxes_count",
                    "warehouse_id",
                    "is_truck",
                    "is_transport",
                    "commercial_invoice_url",
                    "packing_list_url",
                    "customs_file_url",
                    "entry_type",
                    "is_official_shipper",
                    "has_live_unloading_charge",
                    "container_standard",
                    "currency",
                    "item_count",
                    "item_mounted_count",
                    "item_real_count",
                    "count_status",
                    "state_table",
                    "arrived_truck_count",
                    "created_at",
                    "updated_at",
                    "deleted_at"
                FROM  tmp_new_bulk_warehouse_entries;
                EOF
            );

            // 检查大宗商品总数是否一致
            $v2BulkCount = DB::selectOne("
                SELECT COUNT(*) AS totalcount FROM v2_warehouse_entries WHERE data_type = 'bulk_commodity';
            ");
            if ($bulkOldCount->totalcount == $v2BulkCount->totalcount) {
                $this->info('bulk_warehouse_entries 合并 success，before:' . $bulkOldCount->totalcount . ' - after:' . $v2BulkCount->totalcount);
            } else {
                $this->error('bulk_warehouse_entries 合并 fail:' . $bulkOldCount->totalcount . ' - after:' . $v2BulkCount->totalcount, 'error');
            }

            // 检查总数是否一致
            $v2TotalCount = DB::selectOne("
                SELECT COUNT(*) AS totalcount FROM v2_warehouse_entries;
            ");
            if (($oldCount->totalcount + $bulkOldCount->totalcount) == $v2TotalCount->totalcount) {
                $this->info('all 合并 success，before:' . $oldCount->totalcount + $bulkOldCount->totalcount . ' - after:' . $v2TotalCount->totalcount);
            } else {
                $this->error('all 合并 fail:' . $oldCount->totalcount + $bulkOldCount->totalcount . ' - after:' . $v2TotalCount->totalcount, 'error');
            }

            // 恢复外键约束
            // 所有数据处理完以后再添加约束
            DB::statement("
                ALTER TABLE bulk_warehouse_entry_boxes
                ADD CONSTRAINT bulk_warehouse_entry_boxes_entry_id_foreign FOREIGN KEY (entry_id)
                REFERENCES v2_warehouse_entries(id)
                ON DELETE SET NULL;
            ");
            DB::statement("
                ALTER TABLE warehouse_entry_boxes
                ADD CONSTRAINT warehouse_entry_boxes_entry_id_foreign FOREIGN KEY (entry_id)
                REFERENCES v2_warehouse_entries(id)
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
