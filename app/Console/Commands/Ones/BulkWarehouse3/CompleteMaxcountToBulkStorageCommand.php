<?php

namespace App\Console\Commands\Ones\BulkWarehouse3;

use App\Helper;
use Illuminate\Console\Command;
use Illuminate\Console\ConfirmableTrait;
use Illuminate\Support\Facades\DB;

class CompleteMaxcountToBulkStorageCommand extends Command
{
    use ConfirmableTrait;

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'ones:bulkWarehouse3:complete-maxcount-to-bulk {--rollback=0}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '为大宗非转运储位补齐 maxcount';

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

        $rollback = (int)$this->option('rollback');

        // 回滚
        if ($rollback) {
            // 确保有备份表时才进行回滚
            DB::beginTransaction();
            try {
                $this->handelMsg('开始回滚数据');

                $this->handelMsg('开始回滚储位表');
                DB::statement("DROP TABLE v2_warehouses_storages;");
                DB::statement("CREATE TABLE v2_warehouses_storages (LIKE bak_v2_warehouses_storages_06);");
                DB::statement("INSERT INTO v2_warehouses_storages SELECT * FROM bak_v2_warehouses_storages_06;");

                DB::commit();
            } catch (\Throwable $th) {
                DB::rollBack();
                $this->handelMsg('回滚数据出错：' . $th->getMessage(), 'error');
                throw $th;
            }

            $this->handelMsg('回滚完成。');

            return;
        } else {
            // 备份数据表
            DB::beginTransaction();
            try {
                $this->handelMsg('开始备份储位表');
                DB::statement("DROP TABLE IF EXISTS bak_v2_warehouses_storages_06;");
                DB::statement("CREATE TABLE  bak_v2_warehouses_storages_06 (LIKE v2_warehouses_storages);");
                DB::statement("INSERT INTO bak_v2_warehouses_storages_06 SELECT * FROM v2_warehouses_storages;");

                DB::commit();
            } catch (\Throwable $th) {
                DB::rollBack();
                $this->handelMsg('备份数据出错：' . $th->getMessage(), 'error');
                throw $th;
            }
        }

        // 查询 maxcount 为 null 的正在占用的非转运大宗储位
        $containersMaxcountIsNullSql = <<<EOF
            SELECT count(*) as totalcount FROM v2_warehouses_storages
            WHERE data_type = 'bulk_commodity'
            AND maxcount IS NULL
            AND user_id IS NOT NULL
            AND type in ('box', 'truck');
        EOF;
        $containersMaxcountIsNullCountBefore = DB::selectOne($containersMaxcountIsNullSql)->totalcount;
        $this->handelMsg('补全之前没有 maxcount 的储位数量：' . $containersMaxcountIsNullCountBefore);

        DB::beginTransaction();
        try {
            // 设置储位对应的 maxcount
            $this->handelMsg('开始设置储位对应的 maxcount');
            DB::statement(<<<EOF
                UPDATE v2_warehouses_storages AS ws
                SET maxcount = subquery.total_mounted_count
                FROM (
                    SELECT warehouse_id, container_id, SUM(mounted_count) AS total_mounted_count
                    FROM v2_warehouses_storage_box_commodities
                    WHERE deleted_at IS NULL
                    AND released_at IS NULL
                    AND mounted_count > 0
                    AND warehouse_id IS NOT NULL
                    AND container_id IS NOT NULL
                    AND data_type = 'bulk_commodity'
                    GROUP BY warehouse_id, container_id
                ) AS subquery
                WHERE ws.warehouse_id = subquery.warehouse_id
                AND ws.container_id::integer = subquery.container_id
                AND ws.data_type = 'bulk_commodity'
                AND ws.user_id IS NOT NULL
                AND ws.type in ('box', 'truck');
            EOF);

            DB::commit();
        } catch (\Throwable $th) {
            DB::rollBack();
            $this->handelMsg($th->getMessage(), 'error');
            throw $th;
        }

        $containersMaxcountIsNullCountAfter = DB::selectOne($containersMaxcountIsNullSql)->totalcount;
        $this->handelMsg('补全之后没有 maxcount 的储位数量：' . $containersMaxcountIsNullCountAfter);

        if (0 != $containersMaxcountIsNullCountBefore && 0 != $containersMaxcountIsNullCountAfter) {
            $this->handelMsg('补全之后还存在没有 maxcount 的储位：' . $containersMaxcountIsNullCountAfter, 'error');
        }
    }

    private function handelMsg(string $msg, string $type = 'info')
    {
        if ('info' == $type) {
            $this->info($msg);
        } else {
            $this->error($msg);
        }

        Helper::WriteLog('bulk-warehouse-3-complete-maxcount-to-bulk', $msg);
    }
}
