<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddSalesNameToOutboundOrders extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('outbound_orders', function (Blueprint $table) {
            $table->index('erp_order_id');
        });
        Schema::table('bulk_outbound_orders', function (Blueprint $table) {
            $table->string('sales_name')->nullable();
            $table->string('sales_order_id')->nullable();
            $table->index('sales_order_id');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('outbound_orders', function (Blueprint $table) {
            $table->dropIndex(['erp_order_id']);
        });
        Schema::table('bulk_outbound_orders', function (Blueprint $table) {
            $table->dropColumn('sales_name');
            $table->dropColumn('sales_order_id');
            $table->dropIndex(['sales_order_id']);
        });
    }
}
