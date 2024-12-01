<?php

namespace App\Console\Commands\Ones\BulkWarehouse3;

use App\Helper;
use App\Services\DataType\Scopes\DataTypeScope;
use App\WarehouseStorageHistory;
use Godruoyi\Snowflake\LaravelSequenceResolver;
use Godruoyi\Snowflake\Snowflake;
use Illuminate\Console\Command;
use Illuminate\Console\ConfirmableTrait;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class UpdateRelationTableAfterExpandBulkWarehouseStorageCommand extends Command
{
    use ConfirmableTrait;

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'ones:bulkWarehouse3:update-relation-table-after-expand-bulk-warehouse-storage {--rollback=0}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '展开包含多个SKU的大宗非转运储位以后更新关联数据表';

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

                // 删除物化视图
                DB::statement("DROP MATERIALIZED VIEW IF EXISTS bulk_storage_commodities_matview;");

                $this->handelMsg('开始回滚退仓计划箱子表');
                DB::statement("ALTER TABLE return_plan_entry_box_items DROP CONSTRAINT return_plan_entry_box_items_box_id_foreign;");
                DB::statement("DROP TABLE return_plan_entry_boxes;");
                DB::statement("CREATE TABLE return_plan_entry_boxes (LIKE bak_return_plan_entry_boxes);");
                DB::statement("INSERT INTO return_plan_entry_boxes SELECT * FROM bak_return_plan_entry_boxes;");
                DB::statement("
                    ALTER TABLE bulk_outbound_order_delivery_box_items
                    DROP CONSTRAINT IF EXISTS bulk_outbound_order_delivery_box_items_commodity_id_foreign;
                ");

                $this->handelMsg('开始回滚出入库日志表');
                DB::statement("DROP TABLE v2_warehouse_inventory_logs;");
                DB::statement("CREATE TABLE v2_warehouse_inventory_logs (LIKE bak_v2_warehouse_inventory_logs);");
                DB::statement("INSERT INTO v2_warehouse_inventory_logs SELECT * FROM bak_v2_warehouse_inventory_logs;");

                $this->handelMsg('开始回滚大宗商品弃置记录表');
                DB::statement("DROP TABLE bulk_commodity_discard_records;");
                DB::statement("CREATE TABLE bulk_commodity_discard_records (LIKE bak_bulk_commodity_discard_records);");
                DB::statement("INSERT INTO bulk_commodity_discard_records SELECT * FROM bak_bulk_commodity_discard_records;");

                $this->handelMsg('开始回滚大宗储位占用历史表');
                DB::statement("DROP TABLE bulk_storage_histories;");
                DB::statement("CREATE TABLE bulk_storage_histories (LIKE bak_bulk_storage_histories);");
                DB::statement("INSERT INTO bulk_storage_histories SELECT * FROM bak_bulk_storage_histories;");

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
                $this->handelMsg('开始备份退仓计划箱子表');
                DB::statement("DROP TABLE IF EXISTS bak_return_plan_entry_boxes;");
                DB::statement("CREATE TABLE  bak_return_plan_entry_boxes (LIKE return_plan_entry_boxes);");
                DB::statement("INSERT INTO bak_return_plan_entry_boxes SELECT * FROM return_plan_entry_boxes;");

                $this->handelMsg('开始备份出入库日志表');
                DB::statement("DROP TABLE IF EXISTS bak_v2_warehouse_inventory_logs;");
                DB::statement("CREATE TABLE bak_v2_warehouse_inventory_logs (LIKE v2_warehouse_inventory_logs);");
                DB::statement("INSERT INTO bak_v2_warehouse_inventory_logs SELECT * FROM v2_warehouse_inventory_logs;");

                $this->handelMsg('开始备份大宗商品弃置记录表');
                DB::statement("DROP TABLE IF EXISTS bak_bulk_commodity_discard_records;");
                DB::statement("CREATE TABLE bak_bulk_commodity_discard_records (LIKE bulk_commodity_discard_records);");
                DB::statement("INSERT INTO bak_bulk_commodity_discard_records SELECT * FROM bulk_commodity_discard_records;");

                $this->handelMsg('开始备份大宗储位占用历史表');
                DB::statement("DROP TABLE IF EXISTS bak_bulk_storage_histories;");
                DB::statement("CREATE TABLE bak_bulk_storage_histories (LIKE bulk_storage_histories);");
                DB::statement("INSERT INTO bak_bulk_storage_histories SELECT * FROM bulk_storage_histories;");

                DB::commit();
            } catch (\Throwable $th) {
                DB::rollBack();
                $this->handelMsg('备份数据出错：' . $th->getMessage(), 'error');
                throw $th;
            }
        }

        // 查询临时映射表
        $oldContainerIds = DB::table('tmp_expanded_container_mapping')
            ->select(['old_container_id'])
            ->groupBy('old_container_id')
            ->pluck('old_container_id');

        if (0 == count($oldContainerIds)) {
            $this->handelMsg('没有从临时映射表查询到数据', 'error');
            return;
        }

        $this->handelMsg('临时映射表需要更新的就储位数量：' . count($oldContainerIds));

        // 统计更新前后不符合预期的储位
        $errorContainers = [];

        $progressBar = $this->output->createProgressBar(count($oldContainerIds));
        $progressBar->start();
        foreach ($oldContainerIds as $oldContainerId) {
            $this->handelMsg('开始处理储位 ' . $oldContainerId);

            // 查询新的储位
            $newContainers = DB::table('tmp_expanded_container_mapping')
                ->where('old_container_id', $oldContainerId)
                ->get();

            if (0 == count($newContainers)) {
                $this->handelMsg('没有找到展开以后的储位', 'error');
                return;
            }

            // 更新前
            $oldReturnPlanEntryBoxesCountSql = <<<EOF
                SELECT COUNT(*) AS totalcount FROM return_plan_entry_boxes WHERE container_id = {$oldContainerId};
            EOF;
            $oldReturnPlanEntryBoxesCountBefore = DB::selectOne($oldReturnPlanEntryBoxesCountSql)->totalcount;
            $this->handelMsg('return_plan_entry_boxes 需要更新的数量：' . $oldReturnPlanEntryBoxesCountBefore);

            $oldInventoryLogCountSql = <<<EOF
                SELECT COUNT(*) AS totalcount
                FROM v2_warehouse_inventory_logs
                WHERE container_id = '$oldContainerId'
                AND data_type = 'bulk_commodity';
            EOF;
            $oldInventoryLogCountBefore = DB::selectOne($oldInventoryLogCountSql)->totalcount;
            $this->handelMsg('v2_warehouse_inventory_logs 需要更新的数量：' . $oldInventoryLogCountBefore);

            $oldBulkCommodityDiscardRecordsCountSql = <<<EOF
                SELECT COUNT(*) AS totalcount FROM bulk_commodity_discard_records WHERE container_id = '$oldContainerId';
            EOF;
            $oldBulkCommodityDiscardRecordsCountBefore = DB::selectOne($oldBulkCommodityDiscardRecordsCountSql)->totalcount;
            $this->handelMsg('bulk_commodity_discard_records 需要更新的数量：' . $oldBulkCommodityDiscardRecordsCountBefore);

            $oldBulkStorageHistoriesCountSql = <<<EOF
                SELECT COUNT(*) AS totalcount
                FROM bulk_storage_histories
                WHERE container_id = '$oldContainerId'
                AND released_at IS NULL;
            EOF;
            $oldBulkStorageHistoriesCountBefore = DB::selectOne($oldBulkStorageHistoriesCountSql)->totalcount;
            $this->handelMsg('bulk_storage_histories 需要更新的数量：' . $oldBulkStorageHistoriesCountBefore);

            DB::transaction(function () use ($oldContainerId, $newContainers) {
                // 展开后最新的一个储位
                $lastNewContainer = $newContainers[0];

                // 退仓上架时自动分配储位，上架之前退仓计划箱子不会关联储位，上架以后会关联上架的储位，所以不存在未完成的和储位相关的箱子，只是标记曾经在哪个储位上架的，
                // 因为原储位已经删除，展开后的储位字母储位编号是一致的，所以更新最新的展开以后的储位id给 return_plan_entry_boxes 进行标记即可
                $this->handelMsg('开始更新 return_plan_entry_boxes');
                DB::statement(<<<EOF
                    UPDATE return_plan_entry_boxes
                    SET container_id = '$lastNewContainer->new_container_id'
                    WHERE container_id = '$oldContainerId';
                EOF);

                // 把原来的储位占用历史删除（释放），并根据映射表插入展开以后的储位占用历史，只处理未释放的
                // 同一个储位未释放的占用历史有且只能有一条
                // 查询储位占用历史
                $oldHistory = WarehouseStorageHistory::query()
                    ->withoutGlobalScope(DataTypeScope::class)
                    ->where('container_id', $oldContainerId)
                    ->where('user_id', $lastNewContainer->user_id)
                    ->whereNull('released_at')
                    ->first();

                foreach ($newContainers as $newContainer) {
                    // 根据临时映射表里面的 commodity_id 和储位id 联合进行更新
                    $this->handelMsg('开始更新 v2_warehouse_inventory_logs,commodity_id - ' . $newContainer->commodity_id . '|new_container_id - ' . $newContainer->new_container_id);
                    DB::statement(<<<EOF
                        UPDATE v2_warehouse_inventory_logs
                        SET container_id = '$newContainer->new_container_id'
                        WHERE data_type = 'bulk_commodity'
                        AND container_id = '$oldContainerId'
                        AND commodity_id = '$newContainer->commodity_id'
                    EOF);

                    // 根据临时映射表里面的商品条码和储位id 联合进行更新
                    $this->handelMsg('开始更新 bulk_commodity_discard_records,barCode - ' . $newContainer->barCode . '|new_container_id - ' . $newContainer->new_container_id);
                    DB::statement(<<<EOF
                        UPDATE bulk_commodity_discard_records
                        SET container_id = '$newContainer->new_container_id'
                        WHERE container_id = '$oldContainerId'
                        AND "barCode" = '$newContainer->barCode'
                    EOF);

                    // 处理储位占用历史
                    $this->handelMsg('开始展开 bulk_storage_histories,user_id - ' . $newContainer->user_id . '|new_container_id - ' . $newContainer->new_container_id);
                    // 生成新的储位占用历史
                    $newBulkStorageHistory = new WarehouseStorageHistory();
                    $newBulkStorageHistory->fill($oldHistory->toArray());
                    // 设置新的雪花id
                    $newBulkStorageHistory->id = self::createSnowtId();
                    // 设置新的储位id
                    $newBulkStorageHistory->container_id = $newContainer->new_container_id;
                    $newBulkStorageHistory->save();
                }

                // 更新储位之前存放商品的出入库记录为展开以后的最新的储位id
                $this->handelMsg('开始更新储位之前存放商品的 v2_warehouse_inventory_logs');
                DB::statement(<<<EOF
                    UPDATE v2_warehouse_inventory_logs
                    SET container_id = '$lastNewContainer->new_container_id'
                    WHERE container_id = '$oldContainerId'
                    AND data_type = 'bulk_commodity';
                EOF);

                // 更新储位之前存放商品的弃置记录为展开以后的最新的储位id
                $this->handelMsg('开始更新储位之前存放商品的 v2_warehouse_inventory_logs');
                DB::statement(<<<EOF
                    UPDATE bulk_commodity_discard_records
                    SET container_id = '$lastNewContainer->new_container_id'
                    WHERE container_id = '$oldContainerId';
                EOF);

                // 删除(释放旧的储位占用历史)
                $this->handelMsg('删除(释放旧的储位占用历史) bulk_storage_histories,user_id - ' . $lastNewContainer->user_id . '|old_container_id - ' . $oldContainerId);
                $oldHistory->released_at = now();
                $oldHistory->save();
            });

            // 更新后
            $oldReturnPlanEntryBoxesCountAfter = DB::selectOne($oldReturnPlanEntryBoxesCountSql)->totalcount;
            $this->handelMsg('return_plan_entry_boxes 更新后的数量：' . $oldReturnPlanEntryBoxesCountAfter);
            if (0 != $oldReturnPlanEntryBoxesCountBefore && $oldReturnPlanEntryBoxesCountAfter > 0) {
                $errorContainers[$oldContainerId]['return_plan_entry_boxes'] = 'before:' . $oldReturnPlanEntryBoxesCountBefore . ' - after:' . $oldReturnPlanEntryBoxesCountAfter;
            }

            $oldInventoryLogCountAfter = DB::selectOne($oldInventoryLogCountSql)->totalcount;
            $this->handelMsg('v2_warehouse_inventory_logs 更新后的数量：' . $oldInventoryLogCountAfter);
            if (0 != $oldInventoryLogCountBefore && $oldInventoryLogCountAfter > 0) {
                $errorContainers[$oldContainerId]['v2_warehouse_inventory_logs'] = 'before:' . $oldInventoryLogCountBefore . ' - after:' . $oldInventoryLogCountAfter;
            }

            $oldBulkCommodityDiscardRecordsCountAfter = DB::selectOne($oldBulkCommodityDiscardRecordsCountSql)->totalcount;
            $this->handelMsg('bulk_commodity_discard_records 更新后的数量：' . $oldBulkCommodityDiscardRecordsCountAfter);
            if (0 != $oldBulkCommodityDiscardRecordsCountBefore && $oldBulkCommodityDiscardRecordsCountAfter > 0) {
                $errorContainers[$oldContainerId]['bulk_commodity_discard_records'] = 'before:' . $oldBulkCommodityDiscardRecordsCountBefore . ' - after:' . $oldBulkCommodityDiscardRecordsCountAfter;
            }

            $oldBulkStorageHistoriesCountAfter = DB::selectOne($oldBulkStorageHistoriesCountSql)->totalcount;
            $this->handelMsg('bulk_storage_histories 更新后的数量：' . $oldBulkStorageHistoriesCountAfter);
            if (0 != $oldBulkStorageHistoriesCountBefore && $oldBulkStorageHistoriesCountAfter > 0) {
                $errorContainers[$oldContainerId]['bulk_storage_histories'] = 'before:' . $oldBulkStorageHistoriesCountBefore . ' - after:' . $oldBulkStorageHistoriesCountAfter;
            }

            $progressBar->advance();
            $this->handelMsg('储位：' . $oldContainerId . ' - 处理完成');
        }
        $progressBar->finish();
        $this->handelMsg('errorContainers:' . json_encode($errorContainers), 'error');
    }

    private function handelMsg(string $msg, string $type = 'info')
    {
        if ('info' == $type) {
            $this->info($msg);
        } else {
            $this->error($msg);
        }

        Helper::WriteLog('bulk-warehouse-3-update-relation-table-after-expand-storage', $msg);
    }

    /**
     * 生成雪花id
     */
    public static function createSnowtId()
    {
        $snowflake = new Snowflake(config('snowflake.datacenter_id'), config('snowflake.worker_id'));
        $snowflake->setSequenceResolver(new LaravelSequenceResolver(Cache::store('redis')));
        return $snowflake->id();
    }
}
