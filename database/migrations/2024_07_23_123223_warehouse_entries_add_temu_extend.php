<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class WarehouseEntriesAddTemuExtend extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table("v2_warehouse_entries", function (Blueprint $table) {
            $table->string('stock_apply_type')->nullable()->comment('备货申请类型');
            $table->string('stock_apply_no')->nullable()->comment('备货申请单号');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table("v2_warehouse_entries", function (Blueprint $table) {
            $table->dropColumn('stock_apply_type');
            $table->dropColumn('stock_apply_no');
        });
    }
}
