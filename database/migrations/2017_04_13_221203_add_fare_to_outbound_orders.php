<?php

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

class AddFareToOutboundOrders extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('outbound_orders', function (Blueprint $table) {
            //运费
            $table->decimal('shipping_charge')->nullable();
            $table->decimal('shipping_charge_discount')->nullable();

            //服务费
            $table->decimal('service_charge')->nullable();
            $table->decimal('service_charge_rate')->nullable();

            //燃油费
            $table->decimal('fule_charge')->nullable();

            //处理费
            $table->decimal('processing_charge')->nullable();
            $table->decimal('processing_charge_discount')->nullable();

            //包材费
            $table->decimal('packing_charge')->nullable();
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
            //运费
            $table->dropColumn('shipping_charge');
            $table->dropColumn('shipping_charge_discount');

            //服务费
            $table->dropColumn('service_charge');
            $table->dropColumn('service_charge_rate');

            //燃油费
            $table->dropColumn('fule_charge');

            //处理费
            $table->dropColumn('processing_charge');
            $table->dropColumn('processing_charge_discount');

            //包材费
            $table->dropColumn('packing_charge');
        });
    }
}
