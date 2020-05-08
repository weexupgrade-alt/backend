<?php

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

class CreatedBulkOutOrderDeliveryTempItems extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('bulk_outbound_order_delivery_temp_items', function (Blueprint $table) {
            $table->increments('id');
            $table->integer('delivery_id')->unsigned();
            $table->integer('count')->default(0);
            $table->integer('commodity_id')->unsigned();
            $table->decimal('weight');
            $table->decimal('width');
            $table->decimal('height');
            $table->decimal('length');
            $table->decimal('volume', 10, 2);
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
        Schema::dropIfExists('bulk_outbound_order_delivery_temp_items');
    }
}
