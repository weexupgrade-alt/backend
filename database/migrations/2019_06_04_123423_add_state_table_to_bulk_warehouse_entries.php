<?php

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

class AddStateTableToBulkWarehouseEntries extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('bulk_warehouse_entries', function (Blueprint $table) {
            $table->json('state_table')->nullable();
        });
        Schema::table('bulk_outbound_orders', function (Blueprint $table) {
            $table->json('state_table')->nullable();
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
            $table->dropColumn('state_table');
        });
        Schema::table('bulk_outbound_orders', function (Blueprint $table) {
            $table->dropColumn('state_table');
        });
    }
}
