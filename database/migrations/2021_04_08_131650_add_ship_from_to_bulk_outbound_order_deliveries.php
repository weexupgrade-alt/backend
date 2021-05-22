<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddShipFromToBulkOutboundOrderDeliveries extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('bulk_outbound_order_deliveries', function (Blueprint $table) {
            $table->jsonb('ship_from')->nullable();
        });
        Schema::table('bulk_outbound_orders', function (Blueprint $table) {
            $table->string('bill_third_party_account')->nullable();
            $table->string('bill_third_party_postal_code')->nullable();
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
            $table->dropColumn('ship_from');
        });
        Schema::table('bulk_outbound_orders', function (Blueprint $table) {
            $table->dropColumn('bill_third_party_account')->nullable();
            $table->dropColumn('bill_third_party_postal_code')->nullable();
        });
    }
}
