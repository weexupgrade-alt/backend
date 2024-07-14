<?php

namespace App\Console\Commands\Ones\BulkWarehouse3;

use App\Helper;
use Illuminate\Console\Command;
use Illuminate\Console\ConfirmableTrait;
use Illuminate\Support\Facades\DB;

class InitNonTransportBulkWarehouseStorageAllowTypeCommand extends Command
{
    use ConfirmableTrait;

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'ones:bulkWarehouse3:init-non-transport-bulk-warehouse-storageAllowType {--rollback=0}';

    /**
     * The console command description.
     * 1. 初始化为仅允许下架
     * @var string
     */
    protected $description = '初始化大宗正在占用的非转运储位的允许操作方式为 outbouond';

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
                DB::statement("CREATE TABLE v2_warehouses_storages (LIKE bak_v2_warehouses_storages_05);");
                DB::statement("INSERT INTO v2_warehouses_storages SELECT * FROM bak_v2_warehouses_storages_05;");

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
                DB::statement("DROP TABLE IF EXISTS bak_v2_warehouses_storages_05;");
                DB::statement("CREATE TABLE  bak_v2_warehouses_storages_05 (LIKE v2_warehouses_storages);");
                DB::statement("INSERT INTO bak_v2_warehouses_storages_05 SELECT * FROM v2_warehouses_storages;");

                DB::commit();
            } catch (\Throwable $th) {
                DB::rollBack();
                $this->handelMsg('备份数据出错：' . $th->getMessage(), 'error');
                throw $th;
            }
        }

        // 查询 allow_type = 'all' 的正在占用大宗非转运储位
        $containersStorageAreaIsNullSql = <<<EOF
            SELECT count(*) as totalcount FROM v2_warehouses_storages
            WHERE data_type = 'bulk_commodity'
            AND allow_type = 'all'
            AND user_id IS NOT NULL
            AND type in ('box', 'truck');
        EOF;
        $containersStorageAreaIsNullCountBefore = DB::selectOne($containersStorageAreaIsNullSql)->totalcount;
        $this->handelMsg('初始化之前 allow_type = all 的正在占用的大宗非转运储位数量：' . $containersStorageAreaIsNullCountBefore);

        DB::beginTransaction();
        try {
            // 设置储位允许的操作方式为：outbound
            $this->handelMsg('开始设置储位默认发货区域');
            DB::statement(<<<EOF
                UPDATE v2_warehouses_storages
                SET
                    allow_type = 'outbound'
                WHERE data_type = 'bulk_commodity'
                AND user_id IS NOT NULL
                AND type in ('box', 'truck')
                AND release_at IS NULL;
            EOF);

            DB::commit();
        } catch (\Throwable $th) {
            DB::rollBack();
            $this->handelMsg($th->getMessage(), 'error');
            throw $th;
        }

        $containersStorageAreaIsNullCountAfter = DB::selectOne($containersStorageAreaIsNullSql)->totalcount;
        $this->handelMsg('初始化之后 allow_type = all 的正在占用的大宗非转运储位数量：' . $containersStorageAreaIsNullCountAfter);
    }

    private function handelMsg(string $msg, string $type = 'info')
    {
        if ('info' == $type) {
            $this->info($msg);
        } else {
            $this->error($msg);
        }

        Helper::WriteLog('bulk-warehouse-3-init-non-transport-storage-allow-type', $msg);
    }
}
