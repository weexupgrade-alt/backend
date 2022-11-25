<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CopyModelLogsToBulkWarehouseInventoryLog extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        DB::statement("CREATE TABLE bulk_warehouse_inventory_logs as select * from model_logs limit 0");
        // DB::statement("insert into bulk_warehouse_inventory_logs select * from model_logs");
        Schema::table('bulk_warehouse_inventory_logs', function (Blueprint $table) {
            $table->string('request_id',40)->nullable()->comment('请求唯一ID');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::drop('bulk_warehouse_inventory_logs');
    }
}
