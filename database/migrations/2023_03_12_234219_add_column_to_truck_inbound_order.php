<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddColumnToTruckInboundOrder extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('truck_inbound_orders', function (Blueprint $table) {
            $table->json('charge_table')->nullable();
            $table->decimal('manipulate_fee', 10, 2)->default(0)->comment('仓库操作费');
        });
        Schema::table('truck_outbound_orders', function (Blueprint $table) {
            $table->renameColumn('charge_details', 'charge_table');
            $table->timestamp('paused_time')->nullable()->comment('暂扣时间');
            $table->decimal('shipping_fee', 10, 2)->default(0)->comment('运费');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('truck_inbound_orders', function (Blueprint $table) {
            $table->dropColumn('charge_table');
            $table->dropColumn('manipulate_fee');
        });
        Schema::table('truck_outbound_orders', function (Blueprint $table) {
            $table->renameColumn('charge_table', 'charge_details');
            $table->dropColumn('paused_time');
            $table->dropColumn('shipping_fee');
        });
    }
}
