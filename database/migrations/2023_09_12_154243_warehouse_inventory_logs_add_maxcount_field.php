<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class WarehouseInventoryLogsAddMaxcountField extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('warehouse_inventory_logs', function (Blueprint $table) {
            $table->integer('before_maxcount')->default(0)->comment('之前最大数量');
            $table->integer('after_maxcount')->default(0)->comment('之后最大数量');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('warehouse_inventory_logs', function (Blueprint $table) {
            $table->dropColumn(['before_maxcount', 'after_maxcount']);
        });
    }
}
