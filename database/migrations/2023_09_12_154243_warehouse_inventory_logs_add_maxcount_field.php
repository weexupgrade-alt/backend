<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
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
        Schema::table('warehouse_inventory_logs', function (Blueprint $table) {
            $table->integer('before_maxcount')->default(0)->comment('之前最大数量');
            $table->integer('after_maxcount')->default(0)->comment('之后最大数量');
            // 修改 storage_area 字段名为 storage_area_old
            $table->renameColumn('storage_area', 'storage_area_old');
        });
        Schema::table('warehouse_inventory_logs', function (Blueprint $table) {
            $table->string('storage_area')->default('rack')->comment('区域类型（流通区【rack】，密集区【stack】）');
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
};
