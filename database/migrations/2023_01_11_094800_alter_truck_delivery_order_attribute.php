<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AlterTruckDeliveryOrderAttribute extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('truck_delivery_orders', function (Blueprint $table) {
            $table->text('freePerDiemUntil')->change();
            $table->timestampTz('appointed_at')->nullable();
            $table->timestampTz('loaded_at')->nullable();
            $table->timestampTz('delivered_at')->nullable();
            $table->timestampTz('unloaded_at')->nullable();
            $table->timestampTz('returned_at')->nullable();
            $table->json('history_change')->nullable();
            $table->json('extra_files')->nullable();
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
            $table->timestampTz('freePerDiemUntil')->change();
            $table->dropColumn('appointed_at');
            $table->dropColumn('loaded_at');
            $table->dropColumn('delivered_at');
            $table->dropColumn('unloaded_at');
            $table->dropColumn('returned_at');
            $table->dropColumn('history_change');
            $table->dropColumn('extra_files');
        });
    }
}
