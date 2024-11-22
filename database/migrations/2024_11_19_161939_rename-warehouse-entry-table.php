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
        Schema::rename('batch_outbound_orders', 'outbound_order_picking_batches');
        Schema::rename('bulk_outbound_order_deliveries', 'outbound_order_deliveries');
        Schema::rename('bulk_outbound_order_delivery_box_items', 'outbound_order_delivery_box_items');
        Schema::rename('bulk_outbound_order_delivery_boxes', 'outbound_order_delivery_boxes');
        Schema::rename('bulk_outbound_order_delivery_item_new_barcodes', 'outbound_order_delivery_item_new_barcodes');
        Schema::rename('bulk_outbound_order_delivery_items', 'outbound_order_delivery_items');
        Schema::rename('bulk_outbound_order_delivery_temp_boxes', 'outbound_order_delivery_temp_boxes');
        Schema::rename('bulk_outbound_order_delivery_temp_items', 'outbound_order_delivery_temp_items');
        Schema::rename('order_logistics', 'outbound_order_logistics');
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
        Schema::rename('outbound_order_picking_batches', 'batch_outbound_orders');
        Schema::rename('outbound_order_deliveries', 'bulk_outbound_order_deliveries');
        Schema::rename('outbound_order_delivery_box_items', 'bulk_outbound_order_delivery_box_items');
        Schema::rename('outbound_order_delivery_boxes', 'bulk_outbound_order_delivery_boxes');
        Schema::rename('outbound_order_delivery_items_new_barcodes', 'bulk_outbound_order_delivery_item_new_barcodes');
        Schema::rename('outbound_order_delivery_items', 'bulk_outbound_order_delivery_items');
        Schema::rename('outbound_order_delivery_temp_boxes', 'bulk_outbound_order_delivery_temp_boxes');
        Schema::rename('outbound_order_delivery_temp_items', 'bulk_outbound_order_delivery_temp_items');
        Schema::rename('outbound_order_logistics', 'order_logistics');
    }
};
