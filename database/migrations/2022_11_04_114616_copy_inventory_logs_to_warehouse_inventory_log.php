<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CopyInventoryLogsToWarehouseInventoryLog extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        DB::statement("CREATE TABLE warehouse_inventory_logs as select * from inventory_logs limit 0");
        // DB::statement("insert into warehouse_inventory_logs select * from inventory_logs");
        Schema::table('warehouse_inventory_logs', function (Blueprint $table) {
            $table->string('request_id', 40)->nullable()->comment('请求唯一ID');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::drop('warehouse_inventory_logs');
    }
}
