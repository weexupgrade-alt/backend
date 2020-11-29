<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddStateToWarehouseEntryBoxes extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('warehouse_entry_boxes', function (Blueprint $table) {
            $table->string('state')->default("waiting_check");
        });
        Schema::table('bulk_warehouse_entry_boxes', function (Blueprint $table) {
            $table->string('state')->default("waiting_check");
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('warehouse_entry_boxes', function (Blueprint $table) {
            $table->dropColumn('state');
        });
        Schema::table('bulk_warehouse_entry_boxes', function (Blueprint $table) {
            $table->dropColumn('state');
        });
    }
}
