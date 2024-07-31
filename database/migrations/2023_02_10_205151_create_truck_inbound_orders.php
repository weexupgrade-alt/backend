<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateTruckInboundOrders extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('truck_inbound_orders', function (Blueprint $table) {
            $table->id();
            $table->string('inbound_sn')->index();
            $table->enum('state', ['draft','submitted','processing','finished','uncharged'])->default('draft');
            $table->enum('inbound_type', ['express','partly','full'])->comment('来货方式:快递、散卡/散柜、整柜');
            $table->string('container_number')->comment('柜号');
            $table->string('container_standard')->nullable()->comment('柜型');
            $table->unsignedInteger('user_id')->index();
            $table->foreign('user_id')->references('id')->on('users');
            $table->unsignedBigInteger('warehouse_id')->index();
            $table->foreign('warehouse_id')->references('id')->on('warehouses');
            $table->timestamp('plan_shipping_time')->nullable()->comment('计划入库时间');
            $table->timestamp('actual_shipping_time')->nullable()->comment('入库时间');
            $table->timestamp('finish_time')->nullable()->comment('完成时间');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('truck_inbound_orders');
    }
}
