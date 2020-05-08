<?php

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

class AddWarehouseIdToWarehouseRackStacks extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('warehouse_storage_rakes', function (Blueprint $table) {
            $table->integer('warehouse_id')->default(1);
        });
        Schema::table('warehouse_storage_stacks', function (Blueprint $table) {
            $table->integer('warehouse_id')->default(1);
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('warehouse_storage_rakes', function (Blueprint $table) {
            $table->dropColumn('warehouse_id');
        });
        Schema::table('warehouse_storage_stacks', function (Blueprint $table) {
            $table->dropColumn('warehouse_id');
        });
    }
}
