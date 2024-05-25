<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

class UpdateV2CommoditiesRelatedForeignConstraintAfterCommodityMerge extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        DB::beginTransaction();
        try {
            // 首先判断一下，如果外键存在则不创建
            $result = DB::select("SELECT conname,contype
FROM pg_constraint
WHERE conrelid = 'bulk_outbound_order_delivery_box_items'::regclass and contype='f' and conname='bulk_outbound_order_delivery_box_items_commodity_id_foreign';");
            // 添加新的外键约束
            if (empty($result)) {
                DB::statement("
                ALTER TABLE bulk_outbound_order_delivery_box_items
                ADD CONSTRAINT bulk_outbound_order_delivery_box_items_commodity_id_foreign FOREIGN KEY (commodity_id)
                REFERENCES v2_commodities(id)
                ON DELETE SET NULL;
            ");
            }

            // 首先判断一下，如果外键存在则不创建
            $result = DB::select("SELECT conname,contype
FROM pg_constraint
WHERE conrelid = 'bulk_outbound_order_delivery_items'::regclass and contype='f' and conname='bulk_outbound_order_delivery_items_commodity_id_foreign';");
            if (empty($result)) {
                DB::statement("
                ALTER TABLE bulk_outbound_order_delivery_items
                ADD CONSTRAINT bulk_outbound_order_delivery_items_commodity_id_foreign FOREIGN KEY (commodity_id)
                REFERENCES v2_commodities(id)
                ON DELETE SET NULL;
            ");
            }

            // 首先判断一下，如果外键存在则不创建
            $result = DB::select("SELECT conname,contype
FROM pg_constraint
WHERE conrelid = 'return_plan_entry_box_items'::regclass and contype='f' and conname='return_plan_entry_box_items_commodity_id_foreign';");
            if (empty($result)) {
                DB::statement("
                ALTER TABLE return_plan_entry_box_items
                ADD CONSTRAINT return_plan_entry_box_items_commodity_id_foreign FOREIGN KEY (commodity_id)
                REFERENCES v2_commodities(id)
                ON DELETE SET NULL;
            ");
            }

            // 首先判断一下，如果外键存在则不创建
            $result = DB::select("SELECT conname,contype
FROM pg_constraint
WHERE conrelid = 'bulk_warehouse_entry_box_items'::regclass and contype='f' and conname='bulk_warehouse_entry_box_items_commodity_id_foreign';");
            if (empty($result)) {
                DB::statement("
                ALTER TABLE bulk_warehouse_entry_box_items
                ADD CONSTRAINT bulk_warehouse_entry_box_items_commodity_id_foreign FOREIGN KEY (commodity_id)
                REFERENCES v2_commodities(id)
                ON DELETE SET NULL;
            ");
            }

            // 首先判断一下，如果外键存在则不创建
            $result = DB::select("SELECT conname,contype
FROM pg_constraint
WHERE conrelid = 'order_items'::regclass and contype='f' and conname='order_items_commodity_id_foreign';");
            if (empty($result)) {
                DB::statement("
                ALTER TABLE order_items
                ADD CONSTRAINT order_items_commodity_id_foreign FOREIGN KEY (commodity_id)
                REFERENCES v2_commodities(id)
                ON DELETE SET NULL;
            ");
            }

            // 首先判断一下，如果外键存在则不创建
            $result = DB::select("SELECT conname,contype
FROM pg_constraint
WHERE conrelid = 'warehouse_entry_box_items'::regclass and contype='f' and conname='warehouse_entry_box_items_commodity_id_foreign';");
            if (empty($result)) {
                DB::statement("
                ALTER TABLE warehouse_entry_box_items
                ADD CONSTRAINT warehouse_entry_box_items_commodity_id_foreign FOREIGN KEY (commodity_id)
                REFERENCES v2_commodities(id)
                ON DELETE SET NULL;
            ");
            }
            DB::commit();
        } catch (\Throwable $th) {
            DB::rollBack();
            throw $th;
        }
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        //
    }
}
