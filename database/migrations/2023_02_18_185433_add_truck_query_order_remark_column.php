<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddTruckQueryOrderRemarkColumn extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('truck_query_orders', function (Blueprint $table) {
            $table->mediumText('client_remark')->nullable()->comment('用户备注');
            $table->mediumText('host_remark')->nullable()->comment('HOST备注');
        });
        Schema::table('truck_delivery_orders', function (Blueprint $table) {
            $table->string('freePerDiemUntil')->change();
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('truck_query_orders', function (Blueprint $table) {
            $table->dropColumn('client_remark');
            $table->dropColumn('host_remark');
        });
        Schema::table('truck_delivery_orders', function (Blueprint $table) {
            $table->text('freePerDiemUntil')->change();
        });
    }
}
