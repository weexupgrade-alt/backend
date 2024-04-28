<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        // ------------------------ 大宗相关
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
        // ---------------------- 小包相关
        // 删除外键约束
        DB::statement("
                ALTER TABLE order_items
                DROP CONSTRAINT IF EXISTS  order_items_commodity_id_foreign;
            ");
        DB::statement("
                ALTER TABLE warehouse_entry_box_items
                DROP CONSTRAINT IF EXISTS  warehouse_entry_box_items_commodity_id_foreign;
            ");
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        // ------------------- 大宗相关
        // 恢复外键约束
        DB::statement("
                ALTER TABLE bulk_outbound_order_delivery_box_items
                ADD CONSTRAINT bulk_outbound_order_delivery_box_items_commodity_id_foreign FOREIGN KEY (commodity_id)
                REFERENCES bulk_commodities(id)
                ON DELETE SET NULL;
            ");
        DB::statement("
                ALTER TABLE bulk_outbound_order_delivery_items
                ADD CONSTRAINT bulk_outbound_order_delivery_items_commodity_id_foreign FOREIGN KEY (commodity_id)
                REFERENCES bulk_commodities(id)
                ON DELETE SET NULL;
            ");
        DB::statement("
                ALTER TABLE return_plan_entry_box_items
                ADD CONSTRAINT return_plan_entry_box_items_commodity_id_foreign FOREIGN KEY (commodity_id)
                REFERENCES bulk_commodities(id)
                ON DELETE SET NULL;
            ");
        DB::statement("
                ALTER TABLE bulk_warehouse_entry_box_items
                ADD CONSTRAINT bulk_warehouse_entry_box_items_commodity_id_foreign FOREIGN KEY (commodity_id)
                REFERENCES bulk_commodities(id)
                ON DELETE SET NULL;
            ");

        // ----------------------- 小包相关
        DB::statement("
                ALTER TABLE order_items
                ADD CONSTRAINT order_items_commodity_id_foreign FOREIGN KEY (commodity_id)
                REFERENCES commodities(id)
                ON DELETE SET NULL;
            ");
        DB::statement("
                ALTER TABLE warehouse_entry_box_items
                ADD CONSTRAINT warehouse_entry_box_items_commodity_id_foreign FOREIGN KEY (commodity_id)
                REFERENCES commodities(id)
                ON DELETE SET NULL;
            ");
    }
};
