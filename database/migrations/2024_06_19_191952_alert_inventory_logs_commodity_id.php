<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;

class AlertInventoryLogsCommodityId extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        DB::statement("alter table v2_warehouse_inventory_logs alter column commodity_id drop not null");
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        DB::statement("alter table v2_warehouse_inventory_logs alter column commodity_id set not null");
    }
}
