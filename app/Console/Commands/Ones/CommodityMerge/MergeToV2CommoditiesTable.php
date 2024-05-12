<?php

namespace App\Console\Commands\Ones\CommodityMerge;

use App\Helper;
use Illuminate\Console\Command;
use Illuminate\Console\ConfirmableTrait;
use Illuminate\Support\Facades\DB;

class MergeToV2CommoditiesTable extends Command
{
    use ConfirmableTrait;

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'ones:commodity-merge:merge-to-v2-commodities-table {--rollback=0}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '合并到 v2-commodities 表';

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
                ALTER TABLE bulk_outbound_order_delivery_box_items
                DROP CONSTRAINT IF EXISTS bulk_outbound_order_delivery_box_items_commodity_id_foreign;
            ");
            DB::statement("
                ALTER TABLE bulk_outbound_order_delivery_items
                DROP CONSTRAINT IF EXISTS  bulk_outbound_order_delivery_items_commodity_id_foreign;
            ");
            DB::statement("
                ALTER TABLE return_plan_entry_box_items
                DROP CONSTRAINT IF EXISTS  return_plan_entry_box_items_commodity_id_foreign;
            ");
            DB::statement("
                ALTER TABLE bulk_warehouse_entry_box_items
                DROP CONSTRAINT IF EXISTS  bulk_warehouse_entry_box_items_commodity_id_foreign;
            ");
            DB::statement("
                ALTER TABLE order_items
                DROP CONSTRAINT IF EXISTS order_items_commodity_id_foreign;
            ");
            DB::statement("
                ALTER TABLE warehouse_entry_box_items
                DROP CONSTRAINT IF EXISTS warehouse_entry_box_items_commodity_id_foreign;
            ");

            // 清空表
            DB::statement("TRUNCATE TABLE v2_commodities CONTINUE IDENTITY RESTRICT;");
            $this->handelMsg('v2_commodities cleared');
            return;
        }

        $allStartTime = microtime(true);
        DB::beginTransaction();
        try {
            // 查询小包商品表总数
            $commodityCount = DB::selectOne("
                SELECT COUNT(*) AS totalcount FROM tmp_new_commodities;
            ");

            // 合并小包商品表
            DB::statement(<<<EOF
                INSERT INTO v2_commodities (
                    id,
                    data_type,
                    "SKU",
                    "barCode",
                    "declareEnglishName",
                    "declareChineseName",
                    description,
                    "declareValue",
                    weight,
                    length,
                    width,
                    height,
                    "platformSKU",
                    "hsCode",
                    provenance,
                    "hasBattery",
                    state,
                    image,
                    url,
                    category_id,
                    sorting_count,
                    user_id,
                    lower_than,
                    shopify_id,
                    created_at,
                    updated_at,
                    deleted_at,
                    merged_at,
                    merged_commodity_id
                )
                SELECT
                    id,
                    'commodity' AS data_type,
                    "SKU",
                    "barCode",
                    "declareEnglishName",
                    "declareChineseName",
                    description,
                    "declareValue",
                    weight,
                    length,
                    width,
                    height,
                    "platformSKU",
                    "hsCode",
                    provenance,
                    "hasBattery",
                    state,
                    image,
                    url,
                    category_id,
                    sorting_count,
                    user_id,
                    lower_than,
                    shopify_id,
                    created_at,
                    updated_at,
                    deleted_at,
                    CURRENT_TIMESTAMP AS merged_at,
                    id AS merged_commodity_id
                FROM tmp_new_commodities;
            EOF);

            // 检查小包商品总数是否一致
            $v2CommodityCount = DB::selectOne("
                SELECT COUNT(*) AS totalcount FROM v2_commodities WHERE data_type = 'commodity';
            ");
            if ($commodityCount->totalcount == $v2CommodityCount->totalcount) {
                $this->handelMsg('commodity merge success，before:' . $commodityCount->totalcount . ' - after:' . $v2CommodityCount->totalcount);
            } else {
                $this->handelMsg('commodity merge fail:' . $commodityCount->totalcount . ' - after:' . $v2CommodityCount->totalcount, 'error');
            }

            // 查询大宗商品表总数
            $bulkCommodityCount = DB::selectOne("
                SELECT COUNT(*) AS totalcount FROM  tmp_new_bulk_commodities;
            ");

            // 合并大宗商品表
            DB::statement(<<<EOF
                INSERT INTO v2_commodities (
                    id,
                    data_type,
                    "SKU",
                    "barCode",
                    "declareEnglishName",
                    "declareChineseName",
                    description,
                    "declareValue",
                    weight,
                    length,
                    width,
                    height,
                    "platformSKU",
                    "hsCode",
                    provenance,
                    "hasBattery",
                    state,
                    image,
                    url,
                    category_id,
                    sorting_count,
                    deprecated_storage_count,
                    user_id,
                    lower_than,
                    return_scan,
                    created_at,
                    updated_at,
                    deleted_at,
                    merged_at,
                    merged_commodity_id
                )
                SELECT
                    bc.id,
                    'bulk_commodity' AS data_type,
                    bc."SKU",
                    bc."barCode",
                    bc."declareEnglishName",
                    bc."declareChineseName",
                    bc.description,
                    bc."declareValue",
                    bc.weight,
                    bc.length,
                    bc.width,
                    bc.height,
                    bc."platformSKU",
                    bc."hsCode",
                    bc.provenance,
                    bc."hasBattery",
                    bc.state,
                    bc.image,
                    bc.url,
                    bc.category_id,
                    bc.sorting_count,
                    bc.deprecated_storage_count,
                    bc.user_id,
                    bc.lower_than,
                    bc.return_scan,
                    bc.created_at,
                    bc.updated_at,
                    bc.deleted_at,
                    CURRENT_TIMESTAMP AS merged_at,
                    CASE
                        WHEN EXISTS (
                            SELECT 1
                            FROM tmp_commodities_intersect_bulk_commodities cib
                            WHERE cib.new_id = bc.id
                        ) THEN (
                            SELECT id
                            FROM tmp_commodities_intersect_bulk_commodities cib
                            WHERE cib.new_id = bc.id
                        ) ELSE bc.id
                    END AS merged_commodity_id
                FROM  tmp_new_bulk_commodities AS bc;
                EOF
            );

            // 检查大宗商品总数是否一致
            $v2BulkCommodityCount = DB::selectOne("
                SELECT COUNT(*) AS totalcount FROM v2_commodities WHERE data_type = 'bulk_commodity';
            ");
            if ($bulkCommodityCount->totalcount == $v2BulkCommodityCount->totalcount) {
                $this->handelMsg('bulk commodity merge success，before:' . $bulkCommodityCount->totalcount . ' - after:' . $v2BulkCommodityCount->totalcount);
            } else {
                $this->handelMsg('bulk commodity merge fail:' . $bulkCommodityCount->totalcount . ' - after:' . $v2BulkCommodityCount->totalcount, 'error');
            }

            // 检查总数是否一致
            $v2Count = DB::selectOne("
                SELECT COUNT(*) AS totalcount FROM v2_commodities;
            ");
            if (($commodityCount->totalcount + $bulkCommodityCount->totalcount) == $v2Count->totalcount) {
                $this->handelMsg('all merge success，before:' . $commodityCount->totalcount + $bulkCommodityCount->totalcount . ' - after:' . $v2Count->totalcount);
            } else {
                $this->handelMsg('all merge fail:' . $commodityCount->totalcount + $bulkCommodityCount->totalcount . ' - after:' . $v2Count->totalcount, 'error');
            }

            // 恢复外键约束
            // 所有数据处理完以后再添加约束
            DB::statement("
                ALTER TABLE bulk_outbound_order_delivery_box_items
                ADD CONSTRAINT bulk_outbound_order_delivery_box_items_commodity_id_foreign FOREIGN KEY (commodity_id)
                REFERENCES v2_commodities(id)
                ON DELETE SET NULL;
            ");
            DB::statement("
                ALTER TABLE bulk_outbound_order_delivery_items
                ADD CONSTRAINT bulk_outbound_order_delivery_items_commodity_id_foreign FOREIGN KEY (commodity_id)
                REFERENCES v2_commodities(id)
                ON DELETE SET NULL;
            ");
            DB::statement("
                ALTER TABLE return_plan_entry_box_items
                ADD CONSTRAINT return_plan_entry_box_items_commodity_id_foreign FOREIGN KEY (commodity_id)
                REFERENCES v2_commodities(id)
                ON DELETE SET NULL;
            ");
            DB::statement("
                ALTER TABLE bulk_warehouse_entry_box_items
                ADD CONSTRAINT bulk_warehouse_entry_box_items_commodity_id_foreign FOREIGN KEY (commodity_id)
                REFERENCES v2_commodities(id)
                ON DELETE SET NULL;
            ");
            DB::statement("
                ALTER TABLE order_items
                ADD CONSTRAINT order_items_commodity_id_foreign FOREIGN KEY (commodity_id)
                REFERENCES v2_commodities(id)
                ON DELETE SET NULL;
            ");
            DB::statement("
                ALTER TABLE warehouse_entry_box_items
                ADD CONSTRAINT warehouse_entry_box_items_commodity_id_foreign FOREIGN KEY (commodity_id)
                REFERENCES v2_commodities(id)
                ON DELETE SET NULL;
            ");
            DB::commit();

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

        if (1 == (int)$this->option('rollback')) {
            Helper::WriteLog('merge-to-v2-commodities-rollback', $msg);
        } else {
            Helper::WriteLog('merge-to-v2-commodities', $msg);
        }
    }
}
