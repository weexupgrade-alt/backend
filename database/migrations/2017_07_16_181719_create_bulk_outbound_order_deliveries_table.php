<?php

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

class CreateBulkOutboundOrderDeliveriesTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('bulk_outbound_order_deliveries', function (Blueprint $table) {
            $table->increments('id');
            $table->integer('order_id')->unsigned();
            $table->foreign('order_id')->references('id')->on('bulk_outbound_orders')->onDelete('cascade');

            $table->string('shipping_channel_key')->nullable();
            //仓库编码
            $table->string('warehouse_code')->nullable();

            $table->string('reference_1')->nullable()->index();
            $table->string('reference_2')->nullable()->index();

            $table->string('third_part_order_id')->nullable()->index();
            // 箱唛地址
            $table->string('packing_slip_url')->nullable();
            $table->json('meta')->nullable();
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
        Schema::dropIfExists('bulk_outbound_order_deliveries');
    }
}
