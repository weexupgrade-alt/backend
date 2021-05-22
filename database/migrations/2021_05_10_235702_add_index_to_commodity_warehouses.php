<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddIndexToCommodityWarehouses extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('commodity_warehouses', function (Blueprint $table) {
            $table->index('commodity_id');
            $table->index('warehouse_id');
        });
        Schema::table('bulk_commodity_warehouses', function (Blueprint $table) {
            $table->index('commodity_id');
            $table->index('warehouse_id');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('commodity_warehouses', function (Blueprint $table) {
            $table->dropIndex(['commodity_id']);
            $table->dropIndex(['warehouse_id']);
        });
        Schema::table('bulk_commodity_warehouses', function (Blueprint $table) {
            $table->dropIndex(['commodity_id']);
            $table->dropIndex(['warehouse_id']);
        });
    }
}
