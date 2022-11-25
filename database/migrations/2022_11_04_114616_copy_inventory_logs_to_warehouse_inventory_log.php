<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CopyInventoryLogs extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        DB::statement("CREATE TABLE warehouse_inventory_logs as select * from inventory_logs limit 0");
        DB::statement("insert into inventory_logs_copy select * from inventory_logs");
        Schema::table('warehouse_inventory_log', function (Blueprint $table) {
            $table->string('request_id', 40)->nullable()->comment('请求唯一ID');
            $table->renameColumn('addQuantity', 'add_quantity');
            $table->renameColumn('addQuantity', 'deduce_quantity');
            $table->renameColumn('beforeQuantity', 'before_quantity');
            $table->renameColumn('afterQuantity', 'after_quantity');
            $table->renameColumn('deduceQuantity', 'deduce_quantity');
            $table->renameColumn('containerId', 'container_id');
            $table->renameColumn('commodityId', 'commodity_id');
            $table->renameColumn('changeMethod', 'change_method');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::drop('inventory_logs_copy');
    }
}
