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

        // ---------------------- 小包相关
        // 删除外键约束
        DB::statement("
                ALTER TABLE order_items
                DROP CONSTRAINT IF EXISTS  order_items_commodity_id_foreign;
            ");
        DB::statement("
                ALTER TABLE v2_warehouse_entry_box_items
                DROP CONSTRAINT IF EXISTS  v2_warehouse_entry_box_items_commodity_id_foreign;
            ");

        // 以下两个表，在某些环境不存在，所以需要，先进行预改名
        DB::statement("ALTER TABLE IF EXISTS bulk_warehouse_entry_box_items RENAME TO v1_bulk_warehouse_entry_box_items;");
        DB::statement("ALTER TABLE IF EXISTS warehouse_entry_box_items RENAME TO v1_warehouse_entry_box_items;");

        // 废弃表
        DB::statement("
                ALTER TABLE v1_warehouse_entry_box_items
                DROP CONSTRAINT IF EXISTS  warehouse_entry_box_items_commodity_id_foreign;
            ");
        DB::statement("
                ALTER TABLE v1_bulk_warehouse_entry_box_items
                DROP CONSTRAINT IF EXISTS  bulk_warehouse_entry_box_items_commodity_id_foreign;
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

        // ----------------------- 小包相关
        DB::statement("
                ALTER TABLE order_items
                ADD CONSTRAINT order_items_commodity_id_foreign FOREIGN KEY (commodity_id)
                REFERENCES v2_commodities(id)
                ON DELETE SET NULL;
            ");
        DB::statement("
                ALTER TABLE v2_warehouse_entry_box_items
                ADD CONSTRAINT v2_warehouse_entry_box_items_commodity_id_foreign FOREIGN KEY (commodity_id)
                REFERENCES v2_commodities(id)
                ON DELETE SET NULL;
            ");
    }
};
