<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddSavedChargesToTruckDeliveryOrder extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('truck_delivery_orders', function (Blueprint $table) {
            $table->json('saved_charges')->nullable()->comment('创建送货单的当下时间的费用信息');
        });
        Schema::table('truck_inbound_orders', function (Blueprint $table) {
            $table->json('saved_charges')->nullable()->comment('提交库内操作单的当下时间的费用信息');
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
            $table->dropColumn('saved_charges');
        });
        Schema::table('truck_inbound_orders', function (Blueprint $table) {
            $table->dropColumn('saved_charges');
        });
    }
}
