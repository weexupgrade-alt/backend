<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('v2_warehouses_storages', function (Blueprint $table) {
            $table->string('container_type')->default('default')->comment('储位类型：default 和区域保持一致，tray 卡板区');
        });
        Schema::table('v1_warehouse_inventory_logs', function (Blueprint $table) {
            $table->string('container_type')->default('default')->comment('储位类型：default 和区域保持一致，tray 卡板区');
        });
        Schema::table('v2_warehouse_inventory_logs', function (Blueprint $table) {
            $table->string('container_type')->default('default')->comment('储位类型：default 和区域保持一致，tray 卡板区');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('v2_warehouses_storages', function (Blueprint $table) {
            $table->dropColumn('container_type');
        });
        Schema::table('v1_warehouse_inventory_logs', function (Blueprint $table) {
            $table->dropColumn('container_type');
        });
        Schema::table('v2_warehouse_inventory_logs', function (Blueprint $table) {
            $table->dropColumn('container_type');
        });
    }
};
