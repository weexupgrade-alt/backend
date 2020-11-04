<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddBaseShippingAdditionalChargeToBulkOutboundOrderDeliveryBoxes extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('bulk_outbound_order_delivery_boxes', function (Blueprint $table) {
            $table->decimal('base_shipping_additional_charge')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('bulk_outbound_order_delivery_boxes', function (Blueprint $table) {
            $table->dropColumn('base_shippiadditional_ng_charge');
        });
    }
}
