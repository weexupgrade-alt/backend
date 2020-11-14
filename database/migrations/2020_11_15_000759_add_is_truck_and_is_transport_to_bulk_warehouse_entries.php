<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddIsTruckAndIsTransportToBulkWarehouseEntries extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('bulk_warehouse_entries', function (Blueprint $table) {
            $table->boolean('is_truck')->default(false);
            $table->boolean('is_transport')->default(false);
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('bulk_warehouse_entries', function (Blueprint $table) {
            $table->dropColumn('is_truck');
            $table->dropColumn('is_transport');
        });
    }
}
