<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class ChangeTrackingNumberInWarehouseEntries extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('warehouse_entries', function (Blueprint $table) {
            $table->string('trackingNumber', 10240)->change();
        });
        Schema::table('bulk_warehouse_entries', function (Blueprint $table) {
            $table->string('trackingNumber', 10240)->change();
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('warehouse_entries', function (Blueprint $table) {
            $table->string('trackingNumber', 255)->change();
        });
        Schema::table('bulk_warehouse_entries', function (Blueprint $table) {
            $table->string('trackingNumber', 255)->change();
        });
    }
}
