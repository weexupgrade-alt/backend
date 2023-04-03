<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddColumnToTruckOutboundOrder extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('truck_outbound_orders', function (Blueprint $table) {
            $table->decimal('custom_fee', 10, 2)->default(0)->comment('自提费');
            $table->integer('actual_count')->unsigned()->default(0)->comment('实到件数');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('truck_outbound_orders', function (Blueprint $table) {
            $table->dropColumn('custom_fee');
            $table->dropColumn('actual_count');
        });
    }
}
