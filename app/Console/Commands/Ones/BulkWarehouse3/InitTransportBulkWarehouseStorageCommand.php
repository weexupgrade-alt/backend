<?php

namespace App\Console\Commands\Ones\BulkWarehouse3;

use App\Helper;
use Illuminate\Console\Command;
use Illuminate\Console\ConfirmableTrait;
use Illuminate\Support\Facades\DB;

class InitTransportBulkWarehouseStorageCommand extends Command
{
    use ConfirmableTrait;

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'ones:bulkWarehouse3:init-transport-bulk-warehouse-storage {--rollback=0}';

    /**
     * The console command description.
     * 1. 初始化为仅允许下架
     * 2. 转运标识 is_transport
     * 3. 是否已满 is_full ，默认为 false
     * 4. 发货区域，需要初始化为密集区 stack
     * @var string
     */
    protected $description = '初始化大宗转运储位相关字段';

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
                DB::statement("CREATE TABLE v2_warehouses_storages (LIKE bak_v2_warehouses_storages_03);");
                DB::statement("INSERT INTO v2_warehouses_storages SELECT * FROM bak_v2_warehouses_storages_03;");

                $this->handelMsg('开始回滚储位箱子表');
                DB::statement("DROP TABLE v2_warehouses_storage_boxes;");
                DB::statement("CREATE TABLE v2_warehouses_storage_boxes (LIKE bak_v2_warehouses_storage_boxes_03);");
                DB::statement("INSERT INTO v2_warehouses_storage_boxes SELECT * FROM bak_v2_warehouses_storage_boxes_03;");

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
                DB::statement("DROP TABLE IF EXISTS bak_v2_warehouses_storages_03;");
                DB::statement("CREATE TABLE  bak_v2_warehouses_storages_03 (LIKE v2_warehouses_storages);");
                DB::statement("INSERT INTO bak_v2_warehouses_storages_03 SELECT * FROM v2_warehouses_storages;");

                $this->handelMsg('开始备份储位箱子表');
                DB::statement("DROP TABLE IF EXISTS bak_v2_warehouses_storage_boxes_03;");
                DB::statement("CREATE TABLE  bak_v2_warehouses_storage_boxes_03 (LIKE v2_warehouses_storage_boxes);");
                DB::statement("INSERT INTO bak_v2_warehouses_storage_boxes_03 SELECT * FROM v2_warehouses_storage_boxes;");

                DB::commit();
            } catch (\Throwable $th) {
                DB::rollBack();
                $this->handelMsg('备份数据出错：' . $th->getMessage(), 'error');
                throw $th;
            }
        }

        // 查询 storage_area 为 null, 或 allow_type = 'all', 或 is_full <> false 的正在占用的转运大宗储位
        $containersStorageAreaIsNullSql = <<<EOF
            SELECT count(*) as totalcount FROM v2_warehouses_storages
            WHERE data_type = 'bulk_commodity'
            AND (
                storage_area IS NULL
                OR allow_type = 'all'
                OR is_full <> false
            )
            AND user_id IS NOT NULL
            AND type in ('transport_box', 'transport_truck');
        EOF;
        $containersStorageAreaIsNullCountBefore = DB::selectOne($containersStorageAreaIsNullSql)->totalcount;
        $this->handelMsg('初始化之前 storage_area 为 null, 或 allow_type = all, 或 is_full <> false 的正在占用的储位数量：' . $containersStorageAreaIsNullCountBefore);

        // 查询 is_transport 为 false 的转运大宗储位
        $containersIsTransportIsFalseSql = <<<EOF
            SELECT count(*) as totalcount FROM v2_warehouses_storages
            WHERE data_type = 'bulk_commodity'
            AND is_transport = false
            AND type in ('transport_box', 'transport_truck');
        EOF;
        $containersIsTransportIsFalseCountBefore = DB::selectOne($containersIsTransportIsFalseSql)->totalcount;
        $this->handelMsg('初始化之前 is_transport = false 的储位数量：' . $containersIsTransportIsFalseCountBefore);

        // 查询 storage_area 为 null 的正在占用的转运大宗储位箱子
        $storageBoxesStorageAreaIsNullSql = <<<EOF
            SELECT count(*) as totalcount FROM v2_warehouses_storage_boxes wsb
            INNER JOIN v2_warehouses_storages ws on wsb.container_id = ws.id
            WHERE wsb.data_type = 'bulk_commodity'
            AND wsb.storage_area IS NULL
            AND ws.user_id IS NOT NULL
            AND ws.type in ('transport_box', 'transport_truck')
            AND wsb.deleted_at IS NULL;
        EOF;
        $storageBoxesStorageAreaIsNullCountBefore = DB::selectOne($storageBoxesStorageAreaIsNullSql)->totalcount;
        $this->handelMsg('初始化之前没有 storage_area 的储位箱子数量：' . $storageBoxesStorageAreaIsNullCountBefore);

        DB::beginTransaction();
        try {
            // 设置储位默认发货区域为： stack，允许的操作方式为：outbound,是否放满为：false
            $this->handelMsg('开始设置储位默认发货区域');
            DB::statement(<<<EOF
                UPDATE v2_warehouses_storages
                SET
                    storage_area = 'stack',
                    allow_type = 'outbound',
                    is_full = false
                WHERE data_type = 'bulk_commodity'
                AND storage_area IS NULL
                AND user_id IS NOT NULL
                AND type in ('transport_box', 'transport_truck')
                AND release_at IS NULL;
            EOF);

            // 设置储位的 is_transport = true
            $this->handelMsg('开始设置储位的 is_transport');
            DB::statement(<<<EOF
                UPDATE v2_warehouses_storages
                SET is_transport = true
                WHERE data_type = 'bulk_commodity'
                AND is_transport = false
                AND type in ('transport_box', 'transport_truck');
            EOF);

            // 设置 v2_warehouses_storage_boxes 的默认发货区域
            $this->handelMsg('开始设置储位箱子默认发货区域');
            DB::statement(<<<EOF
                UPDATE v2_warehouses_storage_boxes wsb
                SET storage_area = 'stack'
                FROM v2_warehouses_storages ws
                WHERE wsb.container_id = ws.id
                AND wsb.data_type = 'bulk_commodity'
                AND wsb.storage_area IS NULL
                AND ws.user_id IS NOT NULL
                AND ws.type in ('transport_box', 'transport_truck')
                AND wsb.deleted_at IS NULL;
            EOF);

            DB::commit();
        } catch (\Throwable $th) {
            DB::rollBack();
            $this->handelMsg($th->getMessage(), 'error');
            throw $th;
        }

        $containersStorageAreaIsNullCountAfter = DB::selectOne($containersStorageAreaIsNullSql)->totalcount;
        $this->handelMsg('初始化之后 storage_area 为 null, 或 allow_type = all, 或 is_full <> false 的正在占用的储位数量：' . $containersStorageAreaIsNullCountAfter);

        if (0 != $containersStorageAreaIsNullCountBefore && 0 != $containersStorageAreaIsNullCountAfter) {
            $this->handelMsg('初始化之后还存在没有默认发货区域的储位：' . $containersStorageAreaIsNullCountAfter, 'error');
        }

        $containersIsTransportIsFalseCountAfter = DB::selectOne($containersIsTransportIsFalseSql)->totalcount;
        $this->handelMsg('初始化之后 is_transport = false 的储位数量：' . $containersIsTransportIsFalseCountAfter);

        if (0 != $containersIsTransportIsFalseCountBefore && 0 != $containersIsTransportIsFalseCountAfter) {
            $this->handelMsg('初始化之后还存在 is_transport = false 的储位箱子：' . $containersIsTransportIsFalseCountAfter, 'error');
        }

        $storageBoxesStorageAreaIsNullCountAfter = DB::selectOne($storageBoxesStorageAreaIsNullSql)->totalcount;
        $this->handelMsg('初始化之后没有 storage_area 的储位箱子数量：' . $storageBoxesStorageAreaIsNullCountAfter);

        if (0 != $storageBoxesStorageAreaIsNullCountBefore && 0 != $storageBoxesStorageAreaIsNullCountAfter) {
            $this->handelMsg('初始化之后还存在没有 storage_area 的储位箱子：' . $storageBoxesStorageAreaIsNullCountAfter, 'error');
        }
    }

    private function handelMsg(string $msg, string $type = 'info')
    {
        if ('info' == $type) {
            $this->info($msg);
        } else {
            $this->error($msg);
        }

        Helper::WriteLog('bulk-warehouse-3-init-transport-storage', $msg);
    }
}
