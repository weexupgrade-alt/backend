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
            $table->decimal('truck_unloading', 10, 2)->default(0)->comment('卸柜费');
        });
        Schema::table('truck_outbound_orders', function (Blueprint $table) {
            $table->renameColumn('charge_details', 'charge_table');
            $table->timestamp('paused_time')->nullable()->comment('暂扣时间');
            $table->decimal('drayage', 10, 2)->default(0)->comment('运费');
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
            $table->dropColumn('truck_unloading');
        });
        Schema::table('truck_outbound_orders', function (Blueprint $table) {
            $table->renameColumn('charge_table', 'charge_details');
            $table->dropColumn('paused_time');
            $table->dropColumn('drayage');
        });
    }
}
