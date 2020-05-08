<?php

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

class AddShipmentTypeAndIsPartneredToTableBulkOutboundOrderDeliveries extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('bulk_outbound_order_deliveries', function (Blueprint $table) {
            $table->boolean('is_partnered')->default(false);
            $table->string('shipment_type')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('bulk_outbound_order_deliveries', function (Blueprint $table) {
            $table->dropColumn('is_partnered');
            $table->dropColumn('shipment_type');
        });
    }
}
