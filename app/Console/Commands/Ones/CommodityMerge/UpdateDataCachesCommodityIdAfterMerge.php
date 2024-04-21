<?php

namespace App\Console\Commands\Ones\CommodityMerge;

use App\Helper;
use Illuminate\Console\Command;
use Illuminate\Console\ConfirmableTrait;
use Illuminate\Support\Facades\DB;

class UpdateDataCachesCommodityIdAfterMerge extends Command
{
    use ConfirmableTrait;

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'ones:commodity-merge:update-data-caches-commodity-id-after-merge {--rollback=0}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '更新 data caches 中的 commodity_id';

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
            if (1 == (int)$this->option('rollback')) {
                // 回滚
                $this->rollbackTable();
            } else {
                // 更新
                $this->updateTable();
            }

            DB::commit();
            $this->handelMsg('all total time:' . number_format((microtime(true) - $allStartTime) * 1000, 2) . 'ms');
        } catch (\Throwable $th) {
            DB::rollBack();
            $this->handelMsg('something error:' . $th->getMessage(), 'error');
        }
    }

    private function updateTable()
    {
        $startTime = microtime(true);

        $totalCountSql = "
            SELECT id,merged_commodity_id FROM v2_commodities
            WHERE id <> merged_commodity_id
            AND merged_commodity_id IN (
                SELECT CAST(field3->0->0 AS bigint) AS commodity_id FROM data_caches WHERE version->>'cached_commodities'='false'
            );
        ";

        $updateSql = "
            UPDATE data_caches
            SET version = jsonb_set(
                version::jsonb,
                '{cached_commodities}', 'true'
            )
            WHERE CAST(field3->0->0 AS bigint) in (
                select merged_commodity_id from v2_commodities where id <> merged_commodity_id AND merged_commodity_id in (
                    select CAST(field3->0->0 AS bigint) AS commodity_id from data_caches where version->>'cached_commodities'='false'
                )
            );
        ";

        $this->handelMsg('start update:data_caches');
        $this->handelMsg('select totalCount sql:' . $totalCountSql);
        $before = count(DB::select($totalCountSql));
        $this->handelMsg('data_caches before update:' . $before);
        $this->handelMsg('update sql:' . $updateSql);
        DB::update($updateSql);
        $after = count(DB::select($totalCountSql));
        $this->handelMsg('data_caches after update:' . $after);
        $this->handelMsg('complete update:data_caches');
        $this->handelMsg('total time:' . number_format((microtime(true) - $startTime) * 1000, 2) . 'ms');


        if (0 != $before && $after > 0) {
            $this->handelMsg('after count > 0 fail', 'error');
        } else {
            $this->handelMsg('after count = 0 success');
        }
    }

    private function rollbackTable()
    {
        $startTime = microtime(true);

        $totalCountSql = "
            SELECT id,merged_commodity_id FROM v2_commodities
            WHERE id <> merged_commodity_id
            AND merged_commodity_id IN (
                SELECT CAST(field3->0->0 AS bigint) AS commodity_id FROM data_caches WHERE version->>'cached_commodities'='true'
            );
        ";

        $updateSql = "
            UPDATE data_caches
            SET version = jsonb_set(
                version::jsonb,
                '{cached_commodities}', 'false'
            )
            WHERE CAST(field3->0->0 AS bigint) in (
                select merged_commodity_id from v2_commodities where id <> merged_commodity_id AND merged_commodity_id in (
                    select CAST(field3->0->0 AS bigint) AS commodity_id from data_caches where version->>'cached_commodities'='true'
                )
            );
        ";

        $this->handelMsg('start rollback:data_caches');
        $this->handelMsg('select totalCount sql:' . $totalCountSql);
        $before = count(DB::select($totalCountSql));
        $this->handelMsg('data_caches before rollback:' . $before);
        $this->handelMsg('rollback sql:' . $updateSql);
        DB::update($updateSql);
        $after = count(DB::select($totalCountSql));
        $this->handelMsg('data_caches after rollback:' . $after);
        $this->handelMsg('complete rollback:data_caches');
        $this->handelMsg('total time:' . number_format((microtime(true) - $startTime) * 1000, 2) . 'ms');

        if (0 != $before && $after > 0) {
            $this->handelMsg('after count > 0 fail', 'error');
        } else {
            $this->handelMsg('after count = 0 success');
        }
    }

    private function handelMsg(string $msg, string $type = 'info')
    {
        if ('info' == $type) {
            $this->info($msg);
        } else {
            $this->error($msg);
        }

        if (1 == (int)$this->option('rollback')) {
            Helper::WriteLog('rollback-data-caches-commodity-id-after-merge', $msg);
        } else {
            Helper::WriteLog('update-data-caches-commodity-id-after-merge', $msg);
        }
    }
}
