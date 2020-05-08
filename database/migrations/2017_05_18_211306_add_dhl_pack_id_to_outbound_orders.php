<?php

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

class AddDhlPackIdToOutboundOrders extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('outbound_orders', function (Blueprint $table) {
            $table->string('dhl_packing_id')->nullable();
            $table->string('dhl_packing_request_id')->nullable();
            $table->boolean('dhl_packing_is_closeout')->nullable()->index();
        });

        Schema::table('return_orders', function (Blueprint $table) {
            $table->string('dhl_packing_id')->nullable();
            $table->string('dhl_packing_request_id')->nullable();
            $table->boolean('dhl_packing_is_closeout')->nullable()->index();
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
            $table->dropColumn('dhl_packing_id');
            $table->dropColumn('dhl_packing_request_id');
            $table->dropColumn('dhl_packing_is_closeout');
        });


        Schema::table('return_orders', function (Blueprint $table) {
            $table->dropColumn('dhl_packing_id');
            $table->dropColumn('dhl_packing_request_id');
            $table->dropColumn('dhl_packing_is_closeout');
        });
    }
}
