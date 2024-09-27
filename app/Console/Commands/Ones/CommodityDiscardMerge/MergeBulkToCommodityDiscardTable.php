<?php

namespace App\Console\Commands\Ones\CommodityDiscardMerge;

use App\Helper;
use Illuminate\Console\Command;
use Illuminate\Console\ConfirmableTrait;
use Illuminate\Support\Facades\DB;

class MergeBulkToCommodityDiscardTable extends Command
{
    use ConfirmableTrait;

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'ones:commodity-discard-merge:merge-bulk-to-commodity-table';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '合并大宗产品弃置、弃置记录到小包产品弃置相关的表';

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
        DB::beginTransaction();
        try {
            // 查询大宗产品弃置订单表总数
            $bulkDiscardsCount = DB::selectOne("
                SELECT COUNT(*) AS totalcount FROM bulk_commodity_discards;
            ");
            $this->handelMsg('bulk_discard merge start，before:' . $bulkDiscardsCount->totalcount);

            // 查询小包产品弃置订单表总数
            $discardsCount = DB::selectOne("
                SELECT COUNT(*) AS totalcount FROM commodity_discards;
            ");
            $this->handelMsg('commodity merge start，before:' . $discardsCount->totalcount);

            // 合并大宗产品弃置订单表数据到小包产品弃置订单表
            DB::statement(<<<EOF
                INSERT INTO commodity_discards (
                    id,
                    commodity_id,
                    user_id,
                    warehouse_id,
                    count,
                    state,
                    remark,
                    deleted_at,
                    created_at,
                    updated_at
                )
                SELECT
                    id,
                    commodity_id,
                    user_id,
                    warehouse_id,
                    count,
                    state,
                    remark,
                    deleted_at,
                    created_at,
                    updated_at
                FROM bulk_commodity_discards;
            EOF);

            // 查询小包产品弃置订单表总数
            $discardCountAfter = DB::selectOne("
                SELECT COUNT(*) AS totalcount FROM commodity_discards;
            ");

            $this->handelMsg('commodity merge after:' . $discardCountAfter->totalcount);

            if ($discardCountAfter->totalcount == $discardsCount->totalcount + $bulkDiscardsCount->totalcount) {
                $this->handelMsg('bulk_discard merge success');
            } else {
                $this->handelMsg('bulk_discard merge fail', 'error');
            }

            // 查询大宗产品弃置记录表总数
            $bulkDiscardRecordsCount = DB::selectOne("
                SELECT COUNT(*) AS totalcount FROM bulk_commodity_discard_records;
            ");
            $this->handelMsg('bulk_discard merge start，before:' . $bulkDiscardRecordsCount->totalcount);

            // 查询小包产品弃置记录表总数
            $discardRecordsCount = DB::selectOne("
                SELECT COUNT(*) AS totalcount FROM commodity_discard_records;
            ");
            $this->handelMsg('commodity merge start，before:' . $discardRecordsCount->totalcount);

            // 合并大宗产品弃置记录表数据到小包产品弃置记录表
            DB::statement(<<<EOF
                INSERT INTO commodity_discard_records (
                    id,
                    entry_id,
                    warehouse_id,
                    user_id,
                    "barCode",
                    container_id,
                    container,
                    tracking,
                    number,
                    created_at,
                    updated_at
                )
                SELECT
                    id,
                    entry_id,
                    warehouse_id,
                    user_id,
                    "barCode",
                    container_id,
                    container,
                    tracking,
                    number,
                    created_at,
                    updated_at
                FROM bulk_commodity_discard_records;
            EOF);

            // 查询小包产品弃置记录表总数
            $discardRecordsCountAfter = DB::selectOne("
                SELECT COUNT(*) AS totalcount FROM commodity_discard_records;
            ");

            $this->handelMsg('commodity merge after:' . $discardRecordsCountAfter->totalcount);

            if ($discardRecordsCountAfter->totalcount == $discardRecordsCount->totalcount + $bulkDiscardRecordsCount->totalcount) {
                $this->handelMsg('bulk_discard merge success');
            } else {
                $this->handelMsg('bulk_discard merge fail', 'error');
            }

            $this->handelMsg('all total time:' . number_format((microtime(true) - $allStartTime) * 1000, 2) . 'ms');
        } catch (\Throwable $th) {
            DB::rollBack();
            $this->handelMsg('something error:' . $th->getMessage(), 'error');
        }
    }

    private function handelMsg(string $msg, string $type = 'info')
    {
        if ('info' == $type) {
            $this->info($msg);
        } else {
            $this->error($msg);
        }

        Helper::WriteLog('commodity-discard-merge-bulk-to-commodity-table', $msg);
    }
}
