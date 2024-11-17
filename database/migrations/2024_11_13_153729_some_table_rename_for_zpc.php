<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::rename('unique_commodities', 'commodities');
        Schema::rename('warehouse_entries_stock_take_boxes', 'inbound_order_stocktake_boxes');
        Schema::rename('warehouse_entries_stocktake', 'inbound_order_stocktakes');
        Schema::rename('warehouse_entries_stocktake_item', 'inbound_order_stocktake_items');
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::rename('commodities', 'unique_commodities');
        Schema::rename('inbound_order_stocktake_boxes', 'warehouse_entries_stock_take_boxes');
        Schema::rename('inbound_order_stocktakes', 'warehouse_entries_stocktake');
        Schema::rename('inbound_order_stocktake_items', 'warehouse_entries_stocktake_item');
    }
};
