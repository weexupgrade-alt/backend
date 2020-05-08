<?php

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

class CreateBulkOutboundOrderDeliveryBoxItemsTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('bulk_outbound_order_delivery_box_items', function (Blueprint $table) {
            $table->increments('id');
            $table->integer('commodity_id')->unsigned();
            $table->foreign('commodity_id')->references('id')->on('bulk_commodities');

            $table->integer('box_id')->unsigned();
            $table->foreign('box_id')->references('id')->on('bulk_outbound_order_delivery_boxes')->onDelete('cascade');;

            $table->integer('count')->unsigned();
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
        Schema::dropIfExists('bulk_outbound_order_delivery_box_items');
    }
}
