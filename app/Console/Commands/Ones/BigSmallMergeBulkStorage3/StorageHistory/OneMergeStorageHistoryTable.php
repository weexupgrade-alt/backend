<?php

namespace App\Console\Commands\Ones\BigSmallMergeBulkStorage3\StorageHistory;

use App\Helper;
use Illuminate\Console\Command;
use Illuminate\Console\ConfirmableTrait;
use Illuminate\Support\Facades\DB;

/**
 * 此脚本合并小包和大宗storage_history数据到新表
 */
class OneMergeStorageHistoryTable extends Command
{
    use ConfirmableTrait;

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'ones:big-small-merge-three-stage:one-merge-storage-history {--rollback=0}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '合并到 v2_storage_histories 表';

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
            // 清空表
            DB::statement("TRUNCATE TABLE v2_storage_histories CONTINUE IDENTITY RESTRICT;");
            $this->info('v2_storage_histories 数据清除完成');
            return;
        }

        $allStartTime = microtime(true);
        DB::beginTransaction();
        try {
            // 查询小包表总数
            $oldCount = DB::selectOne("
                SELECT COUNT(*) AS totalcount FROM storage_histories;
            ");

            // 合并小包表
            DB::statement(<<<EOF
                INSERT INTO v2_storage_histories (
                    id,
                    data_type,
                    "container_id",
                    "user_id",
                    "type",
                    "held_at",
                    "released_at",
                    "source",
                    "last_paid_at",
                    "next_paid_at",
                    "last_executed_at",
                    "currency",
                    created_at,
                    updated_at
                )
                SELECT
                    id,
                    'commodity' AS data_type,
                    "container_id",
                    "user_id",
                    "type",
                    "held_at",
                    "released_at",
                    "source",
                    "last_paid_at",
                    "next_paid_at",
                    "last_executed_at",
                    "currency",
                    created_at,
                    updated_at
                FROM storage_histories;
            EOF);

            // 检查小包总数是否一致
            $v2Count = DB::selectOne("
                SELECT COUNT(*) AS totalcount FROM v2_storage_histories WHERE data_type = 'commodity';
            ");
            if ($oldCount->totalcount == $v2Count->totalcount) {
                $this->info('storage_histories 合并 success，before:' . $oldCount->totalcount . ' - after:' . $v2Count->totalcount);
            } else {
                $this->error('storage_histories 合并 fail:' . $oldCount->totalcount . ' - after:' . $v2Count->totalcount, 'error');
            }

            // 查询大宗表总数
            $bulkOldCount = DB::selectOne("
                SELECT COUNT(*) AS totalcount FROM  bulk_storage_histories;
            ");

            // 合并大宗表
            DB::statement(<<<EOF
                INSERT INTO v2_storage_histories (
                    id,
                    data_type,
                    "container_id",
                    "user_id",
                    "type",
                    "held_at",
                    "released_at",
                    "source",
                    "last_paid_at",
                    "next_paid_at",
                    "last_executed_at",
                    "currency",
                    created_at,
                    updated_at
                )
                SELECT
                    id,
                    'bulk_commodity' AS data_type,
                    "container_id",
                    "user_id",
                    "type",
                    "held_at",
                    "released_at",
                    "source",
                    "last_paid_at",
                    "next_paid_at",
                    "last_executed_at",
                    "currency",
                    created_at,
                    updated_at
                FROM  bulk_storage_histories;
                EOF
            );

            // 检查大宗总数是否一致
            $v2BulkCount = DB::selectOne("
                SELECT COUNT(*) AS totalcount FROM v2_storage_histories WHERE data_type = 'bulk_commodity';
            ");
            if ($bulkOldCount->totalcount == $v2BulkCount->totalcount) {
                $this->info('storage_histories 合并 success，before:' . $bulkOldCount->totalcount . ' - after:' . $v2BulkCount->totalcount);
            } else {
                $this->error('storage_histories 合并 fail:' . $bulkOldCount->totalcount . ' - after:' . $v2BulkCount->totalcount, 'error');
            }

            // 检查总数是否一致
            $v2TotalCount = DB::selectOne("
                SELECT COUNT(*) AS totalcount FROM v2_storage_histories;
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
