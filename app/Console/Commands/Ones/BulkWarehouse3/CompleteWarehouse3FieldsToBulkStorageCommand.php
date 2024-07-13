<?php

namespace App\Console\Commands\Ones\BulkWarehouse3;

use App\Helper;
use Illuminate\Console\Command;
use Illuminate\Console\ConfirmableTrait;
use Illuminate\Support\Facades\DB;

class CompleteWarehouse3FieldsToBulkStorageCommand extends Command
{
    use ConfirmableTrait;

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'ones:bulkWarehouse3:complete-fields-to-bulk {--rollback=0}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '为大宗非转运储位相关表补齐储位3.0字段';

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
                DB::statement("CREATE TABLE v2_warehouses_storages (LIKE bak_v2_warehouses_storages_02);");
                DB::statement("INSERT INTO v2_warehouses_storages SELECT * FROM bak_v2_warehouses_storages_02;");

                $this->handelMsg('开始回滚储位箱子表');
                DB::statement("DROP TABLE v2_warehouses_storage_boxes;");
                DB::statement("CREATE TABLE v2_warehouses_storage_boxes (LIKE bak_v2_warehouses_storage_boxes_02);");
                DB::statement("INSERT INTO v2_warehouses_storage_boxes SELECT * FROM bak_v2_warehouses_storage_boxes_02;");

                $this->handelMsg('开始回滚储位箱子表商品表');
                DB::statement("DROP TABLE v2_warehouses_storage_box_commodities;");
                DB::statement("CREATE TABLE v2_warehouses_storage_box_commodities (LIKE bak_v2_warehouses_storage_box_commodities_02);");
                DB::statement("INSERT INTO v2_warehouses_storage_box_commodities SELECT * FROM bak_v2_warehouses_storage_box_commodities_02;");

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
                DB::statement("DROP TABLE IF EXISTS bak_v2_warehouses_storages_02;");
                DB::statement("CREATE TABLE  bak_v2_warehouses_storages_02 (LIKE v2_warehouses_storages);");
                DB::statement("INSERT INTO bak_v2_warehouses_storages_02 SELECT * FROM v2_warehouses_storages;");

                $this->handelMsg('开始备份储位箱子表');
                DB::statement("DROP TABLE IF EXISTS bak_v2_warehouses_storage_boxes_02;");
                DB::statement("CREATE TABLE  bak_v2_warehouses_storage_boxes_02 (LIKE v2_warehouses_storage_boxes);");
                DB::statement("INSERT INTO bak_v2_warehouses_storage_boxes_02 SELECT * FROM v2_warehouses_storage_boxes;");

                $this->handelMsg('开始备份储位箱子表商品表');
                DB::statement("DROP TABLE IF EXISTS bak_v2_warehouses_storage_box_commodities_02;");
                DB::statement("CREATE TABLE bak_v2_warehouses_storage_box_commodities_02 (LIKE v2_warehouses_storage_box_commodities);");
                DB::statement("INSERT INTO bak_v2_warehouses_storage_box_commodities_02 SELECT * FROM v2_warehouses_storage_box_commodities;");

                DB::commit();
            } catch (\Throwable $th) {
                DB::rollBack();
                $this->handelMsg('备份数据出错：' . $th->getMessage(), 'error');
                throw $th;
            }
        }

        // 查询 storage_area 为 null 的正在占用的非转运大宗储位
        $containersStorageAreaIsNullSql = <<<EOF
            SELECT count(*) as totalcount FROM v2_warehouses_storages
            WHERE data_type = 'bulk_commodity'
            AND storage_area IS NULL
            AND user_id IS NOT NULL
            AND user_id IS NOT NULL
            AND type in ('box', 'truck');
        EOF;
        $containersStorageAreaIsNullCountBefore = DB::selectOne($containersStorageAreaIsNullSql)->totalcount;
        $this->handelMsg('补全之前没有设置发货区域的储位数量：' . $containersStorageAreaIsNullCountBefore);

        // 查询 commodity_id 为 null 的正在占用的非转运大宗储位
        $containersCommodityIdIsNullSql = <<<EOF
            SELECT count(*) as totalcount FROM v2_warehouses_storages
            WHERE data_type = 'bulk_commodity'
            AND commodity_id IS NULL
            AND user_id IS NOT NULL
            AND type in ('box', 'truck');
        EOF;
        $containersCommodityIdIsNullCountBefore = DB::selectOne($containersCommodityIdIsNullSql)->totalcount;
        $this->handelMsg('补全之前没有 commodity_id 的储位数量：' . $containersCommodityIdIsNullCountBefore);

        // 查询 storage_area 为 null 的正在占用的非转运大宗储位箱子
        $storageBoxesStorageAreaIsNullSql = <<<EOF
            SELECT count(*) as totalcount FROM v2_warehouses_storage_boxes wsb
            INNER JOIN v2_warehouses_storages ws on wsb.container_id = ws.id
            WHERE wsb.data_type = 'bulk_commodity'
            AND wsb.storage_area IS NULL
            AND wsb.deleted_at IS NULL
            AND ws.user_id IS NOT NULL
            AND ws.type in ('box', 'truck');
        EOF;
        $storageBoxesStorageAreaIsNullCountBefore = DB::selectOne($storageBoxesStorageAreaIsNullSql)->totalcount;
        $this->handelMsg('补全之前没有 storage_area 的储位箱子数量：' . $storageBoxesStorageAreaIsNullCountBefore);

        // 查询 container_id, warehouse_id, storage_area, source,source_id 为 null 的正在占用的非转运大宗储位箱子商品
        $storageBoxItemsSomeFieldsIsNullSql = <<<EOF
            SELECT count(*) as totalcount FROM v2_warehouses_storage_box_commodities wsbc
            INNER JOIN v2_warehouses_storage_boxes wsb on wsbc.box_id = wsb.id
            INNER JOIN v2_warehouses_storages ws on wsb.container_id = ws.id
            WHERE wsbc.data_type = 'bulk_commodity'
            AND (
                wsbc.container_id IS NULL
                OR wsbc.warehouse_id IS NULL
                OR wsbc.storage_area IS NULL
                OR wsbc.source IS NULL
                OR wsbc.user_id IS NULL
            )
            AND wsb.deleted_at IS NULL
            AND wsbc.deleted_at IS NULL
            AND wsbc.released_at IS NULL
            AND wsbc.mounted_count > 0
            AND ws.user_id IS NOT NULL
            AND ws.type in ('box', 'truck');
        EOF;
        $storageBoxItemsSomeFieldsIsNullCountBefore = DB::selectOne($storageBoxItemsSomeFieldsIsNullSql)->totalcount;
        $this->handelMsg('补全之前没有储位3字段的储位箱子商品数量：' . $storageBoxItemsSomeFieldsIsNullCountBefore);

        DB::beginTransaction();
        try {
            // 设置储位默认发货区域
            $this->handelMsg('开始设置储位默认发货区域');
            DB::statement(<<<EOF
                UPDATE v2_warehouses_storages
                SET storage_area = 'stack'
                WHERE data_type = 'bulk_commodity'
                AND storage_area IS NULL
                AND user_id IS NOT NULL
                AND type in ('box', 'truck');
            EOF);

            // 设置储位对应的 commodity_id
            $this->handelMsg('开始设置储位对应的 commodity_id');
            DB::statement(<<<EOF
                UPDATE v2_warehouses_storages ws
                SET commodity_id = vsc.commodity_id
                FROM v2_warehouses_storage_boxes vwsb
                JOIN v2_warehouses_storage_box_commodities vsc ON vwsb.id = vsc.box_id
                WHERE ws.id = vwsb.container_id
                AND ws.data_type = 'bulk_commodity'
                AND ws.user_id IS NOT NULL
                AND ws.type in ('box', 'truck')
                AND vwsb.deleted_at IS NULL
                AND vsc.deleted_at IS NULL
                AND vsc.released_at IS NULL
                AND vsc.mounted_count > 0;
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
                AND wsb.deleted_at IS NULL
                AND ws.user_id IS NOT NULL
                AND ws.type in ('box', 'truck');
            EOF);

            // 设置 v2_warehouses_storage_box_commodities container_id, warehouse_id, storage_area, source,source_id 字段
            $this->handelMsg('开始设置储位箱子商品的储位3字段');
            DB::statement(<<<EOF
                UPDATE v2_warehouses_storage_box_commodities wsbc
                SET
                    container_id = subquery.ws_container_id,
                    warehouse_id = subquery.warehouse_id,
                    storage_area = 'stack',
                    source = subquery.source,
                    source_id = subquery.source_id,
                    user_id = subquery.ws_user_id
                FROM (
                    SELECT
                        ws.container_id::integer AS ws_container_id,
                        ws.warehouse_id,
                        ws.user_id as ws_user_id,
                        bwpsb.source,
                        bwpsb.source_id,
                        wsbc.id AS wsbc_id
                    FROM v2_warehouses_storages ws
                    INNER JOIN v2_warehouses_storage_boxes wsb ON ws.id = wsb.container_id
                    INNER JOIN v2_warehouses_storage_box_commodities wsbc ON wsbc.box_id = wsb.id
                    INNER JOIN bulk_warehouses_put_storage_batch bwpsb ON bwpsb.id = wsbc.storage_batch_id
                    WHERE wsbc.data_type = 'bulk_commodity'
                    AND (
                        wsbc.container_id IS NULL
                        OR wsbc.warehouse_id IS NULL
                        OR wsbc.storage_area IS NULL
                        OR wsbc.source IS NULL
                        OR wsbc.source_id IS NULL
                        OR wsbc.user_id IS NULL
                    )
                    AND ws.user_id IS NOT NULL
                    AND ws.type IN ('box', 'truck')
                    AND wsb.deleted_at IS NULL
                    AND wsbc.released_at IS NULL
                    AND wsbc.mounted_count > 0
                    AND wsbc.deleted_at IS NULL
                ) AS subquery
                WHERE wsbc.id = subquery.wsbc_id
                AND wsbc.released_at IS NULL
                AND wsbc.mounted_count > 0
                AND wsbc.deleted_at IS NULL;
            EOF);

            DB::commit();
        } catch (\Throwable $th) {
            DB::rollBack();
            $this->handelMsg($th->getMessage(), 'error');
            throw $th;
        }

        $containersStorageAreaIsNullCountAfter = DB::selectOne($containersStorageAreaIsNullSql)->totalcount;
        $this->handelMsg('补全之后没有设置发货区域的储位数量：' . $containersStorageAreaIsNullCountAfter);

        if (0 != $containersStorageAreaIsNullCountBefore && 0 != $containersStorageAreaIsNullCountAfter) {
            $this->handelMsg('补全之后还存在没有默认发货区域的储位：' . $containersStorageAreaIsNullCountAfter, 'error');
        }

        $containersCommodityIdIsNullCountAfter = DB::selectOne($containersCommodityIdIsNullSql)->totalcount;
        $this->handelMsg('补全之后没有 commodity_id 的储位数量：' . $containersCommodityIdIsNullCountAfter);

        if (0 != $containersCommodityIdIsNullCountBefore && 0 != $containersCommodityIdIsNullCountAfter) {
            $this->handelMsg('补全之后还存在没有 commodity_id 的储位：' . $containersCommodityIdIsNullCountAfter, 'error');
        }

        $storageBoxesStorageAreaIsNullCountAfter = DB::selectOne($storageBoxesStorageAreaIsNullSql)->totalcount;
        $this->handelMsg('补全之后没有 storage_area 的储位箱子数量：' . $storageBoxesStorageAreaIsNullCountAfter);

        if (0 != $storageBoxesStorageAreaIsNullCountBefore && 0 != $storageBoxesStorageAreaIsNullCountAfter) {
            $this->handelMsg('补全之后还存在没有 storage_area 的储位箱子：' . $storageBoxesStorageAreaIsNullCountAfter, 'error');
        }

        $storageBoxItemsSomeFieldsIsNullCountAfter = DB::selectOne($storageBoxItemsSomeFieldsIsNullSql)->totalcount;
        $this->handelMsg('补全之后没有储位3字段的储位箱子商品数量：' . $storageBoxItemsSomeFieldsIsNullCountAfter);

        if (0 != $storageBoxItemsSomeFieldsIsNullCountBefore && 0 != $storageBoxItemsSomeFieldsIsNullCountAfter) {
            $this->handelMsg('补全之后还存在没有储位3字段的储位箱子商品：' . $storageBoxItemsSomeFieldsIsNullCountAfter, 'error');
        }
    }

    private function handelMsg(string $msg, string $type = 'info')
    {
        if ('info' == $type) {
            $this->info($msg);
        } else {
            $this->error($msg);
        }

        Helper::WriteLog('bulk-warehouse-3-complete-fields-to-bulk', $msg);
    }
}
