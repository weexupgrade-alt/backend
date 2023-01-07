<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddColumnToTruckDeliveryOrder extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('truck_delivery_orders', function (Blueprint $table) {
            $table->string('containerNumber')->nullable()->index();
            $table->string('punumber')->nullable();
            $table->string('pod')->nullable()->comment('Proof Of Delivery');
            $table->string('eir')->nullable()->comment('Equipment Interchange Receipt');
            $table->timestampTz('freePerDiemUntil')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('truck_delivery_orders', function (Blueprint $table) {
            $table->dropColumn('containerNumber');
            $table->dropColumn('punumber');
            $table->dropColumn('pod');
            $table->dropColumn('eir');
            $table->dropColumn('freePerDiemUntil');
        });
    }
}
