<?php

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

class AddIdToBulkWarehouseStorage extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('bulk_warehouse_containers', function (Blueprint $table) {
            $table->increments('id');
            $table->dropPrimary('container_id');
            $table->primary('id');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('bulk_warehouse_containers', function (Blueprint $table) {
            $table->dropColumn('id');
            $table->primary('container_id');
        });
    }
}
