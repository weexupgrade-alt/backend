<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::rename('warehouse_entries', 'inbound_orders');
        Schema::rename('warehouse_entry_box_items', 'inbound_order_box_items');
        Schema::rename('warehouse_entry_boxes', 'inbound_order_boxes');
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::rename('inbound_orders', 'warehouse_entries');
        Schema::rename('inbound_order_box_items', 'warehouse_entry_box_items');
        Schema::rename('inbound_order_boxes', 'warehouse_entry_boxes');
    }
};
