<?php

use Illuminate\Database\Migrations\Migration;

return new class extends Migration {
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        //bulk_warehouse_inventory_logs_meta_index meta的gin索引
        DB::statement('CREATE INDEX bulk_warehouse_inventory_logs_meta_index ON bulk_warehouse_inventory_logs USING gin("meta")');
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        //bulk_warehouse_inventory_logs_meta_index meta的gin索引
        DB::statement('DROP INDEX IF EXISTS bulk_warehouse_inventory_logs_meta_index');
    }
};
