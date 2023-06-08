<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('batch_outbound_orders', function (Blueprint $table) {
            $table->bigInteger('warehouse_id')->unsigned()->change();
        });

        Schema::table('bulk_commodity_discards', function (Blueprint $table) {
            $table->bigInteger('warehouse_id')->unsigned()->change();
        });
    }

    public function down(): void
    {
        Schema::table('batch_outbound_orders', function (Blueprint $table) {
            $table->integer('warehouse_id')->unsigned();
        });

        Schema::table('bulk_commodity_discards', function (Blueprint $table) {
            $table->integer('warehouse_id')->unsigned();
        });
    }
};
