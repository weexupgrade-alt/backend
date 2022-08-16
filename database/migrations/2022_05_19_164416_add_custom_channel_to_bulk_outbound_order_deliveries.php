<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddCustomChannelToBulkOutboundOrderDeliveries extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('bulk_outbound_order_deliveries', function (Blueprint $table) {
            $table->tinyInteger('custom_channel')->default(0)->comment('是否自提 0=不是  1=是');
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
            $table->dropColumn('custom_channel');
        });
    }
}
