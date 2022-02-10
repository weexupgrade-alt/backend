<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddSourceToBulkOutboundOrders extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('bulk_outbound_orders', function (Blueprint $table) {
            $table->string('source')->nullable()->comment('订单来源');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('bulk_outbound_orders', function (Blueprint $table) {
            $table->dropColumn('source');
        });
    }
}
