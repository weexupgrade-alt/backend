<?php

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

class AddNumericContainerIdToBulkWarehouseStorages extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('bulk_warehouse_storages', function (Blueprint $table) {
            $table->bigInteger('numeric_container_id')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('bulk_warehouse_storages', function (Blueprint $table) {
            $table->dropColumn('numeric_container_id');
        });
    }
}
