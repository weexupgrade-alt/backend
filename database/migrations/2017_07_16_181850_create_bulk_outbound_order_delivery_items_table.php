<?php

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

class CreateBulkOutboundOrderDeliveryItemsTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('bulk_outbound_order_delivery_items', function (Blueprint $table) {
            $table->increments('id');

            $table->integer('delivery_id')->unsigned();
            $table->foreign('delivery_id')->references('id')->on('bulk_outbound_order_deliveries')->onDelete('cascade');

            $table->integer('count')->default(0);

            $table->integer('commodity_id')->unsigned();
            $table->foreign('commodity_id')->references('id')->on('bulk_commodities');

            $table->string('new_barcode')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('bulk_outbound_order_delivery_items');
    }
}
