<?php

namespace App\Console\Commands\Ones\BulkWarehouse3;

use App\Helper;
use Illuminate\Console\Command;
use Illuminate\Console\ConfirmableTrait;
use Illuminate\Support\Facades\DB;

class SetTakeBatchIdTimeToNonTransportBulkStorageCommand extends Command
{
    use ConfirmableTrait;

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'ones:bulkWarehouse3:set-takeBatchIdTime-to-non-transport-bulk-storage {--rollback=0}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '为大宗非转运储位设置最老批次';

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

        // 如果存在物化视图则删除
        DB::statement("DROP MATERIALIZED VIEW IF EXISTS bulk_storage_commodities_matview;");

        // 回滚
        if ($rollback) {
            // 确保有备份表时才进行回滚
            DB::beginTransaction();
            try {
                $this->handelMsg('开始回滚数据');

                $this->handelMsg('开始回滚储位表');
                DB::statement("DROP TABLE v2_warehouses_storages;");
                DB::statement("CREATE TABLE v2_warehouses_storages (LIKE bak_v2_warehouses_storages_04);");
                DB::statement("INSERT INTO v2_warehouses_storages SELECT * FROM bak_v2_warehouses_storages_04;");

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
                DB::statement("DROP TABLE IF EXISTS bak_v2_warehouses_storages_04;");
                DB::statement("CREATE TABLE  bak_v2_warehouses_storages_04 (LIKE v2_warehouses_storages);");
                DB::statement("INSERT INTO bak_v2_warehouses_storages_04 SELECT * FROM v2_warehouses_storages;");

                DB::commit();
            } catch (\Throwable $th) {
                DB::rollBack();
                $this->handelMsg('备份数据出错：' . $th->getMessage(), 'error');
                throw $th;
            }
        }

        // 查询 take_batch_id 为 null 的正在占用的非转运大宗储位
        $containersStorageAreaIsNullSql = <<<EOF
            SELECT count(*) as totalcount FROM v2_warehouses_storages
            WHERE data_type = 'bulk_commodity'
            AND (
                take_batch_id IS NULL
                OR take_batch_time IS NULL
            )
            AND user_id IS NOT NULL
            AND release_at IS NULL
            AND type in ('box', 'truck');
        EOF;
        $containersStorageAreaIsNullCountBefore = DB::selectOne($containersStorageAreaIsNullSql)->totalcount;
        $this->handelMsg('设置之前 take_batch_id 为 null 的储位数量：' . $containersStorageAreaIsNullCountBefore);

        DB::beginTransaction();
        try {
            // 开始设置最老批次
            $this->handelMsg('开始设置最老批次');
            DB::statement(<<<EOF
                WITH FirstCommodity AS (
                    SELECT DISTINCT ON (container_id, warehouse_id)
                        container_id,
                        warehouse_id,
                        id AS first_id,
                        put_on_at AS first_put_on_at
                    FROM v2_warehouses_storage_box_commodities
                    WHERE data_type = 'bulk_commodity'
                    AND deleted_at IS NULL
                    AND released_at IS NULL
                    AND mounted_count > 0
                    ORDER BY container_id, warehouse_id, put_on_at ASC
                )
                UPDATE v2_warehouses_storages s
                SET take_batch_id = fc.first_id,
                    take_batch_time = fc.first_put_on_at
                FROM FirstCommodity fc
                WHERE s.container_id::integer = fc.container_id
                AND s.warehouse_id = fc.warehouse_id
                AND s.data_type = 'bulk_commodity'
                AND s.user_id IS NOT NULL
                AND s.release_at IS NULL;
            EOF);

            DB::commit();
        } catch (\Throwable $th) {
            DB::rollBack();
            $this->handelMsg($th->getMessage(), 'error');
            throw $th;
        }

        $containersStorageAreaIsNullCountAfter = DB::selectOne($containersStorageAreaIsNullSql)->totalcount;
        $this->handelMsg('设置之后 take_batch_id 为 null 的储位数量：' . $containersStorageAreaIsNullCountAfter);

        if (0 != $containersStorageAreaIsNullCountBefore && 0 != $containersStorageAreaIsNullCountAfter) {
            $this->handelMsg('设置之后还存在 take_batch_id 为 null 的储位：' . $containersStorageAreaIsNullCountAfter, 'error');
        }
    }

    private function handelMsg(string $msg, string $type = 'info')
    {
        if ('info' == $type) {
            $this->info($msg);
        } else {
            $this->error($msg);
        }

        Helper::WriteLog('bulk-warehouse-3-set-takeBatchIdTime-to-non-transport-bulk-storage', $msg);
    }
}
