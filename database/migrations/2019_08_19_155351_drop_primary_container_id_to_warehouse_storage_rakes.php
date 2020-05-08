<?php

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

class DropPrimaryContainerIdToWarehouseStorageRakes extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('warehouse_storage_rakes', function (Blueprint $table) {
            $table->dropUnique('warehouse_storage_rakes_container_id_unique');
            $table->dropPrimary('container_id');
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
            $table->primary('container_id');
        });
    }
}
