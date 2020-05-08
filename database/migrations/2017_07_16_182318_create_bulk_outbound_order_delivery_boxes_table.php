<?php

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

class CreateBulkOutboundOrderDeliveryBoxesTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('bulk_outbound_order_delivery_boxes', function (Blueprint $table) {
            $table->increments('id');

            $table->integer('delivery_id')->unsigned();
            $table->foreign('delivery_id')->references('id')->on('bulk_outbound_order_deliveries')->onDelete('cascade');

            $table->string('state')->nullable();
            $table->json('meta')->nullable();

            $table->unsignedInteger('packing_material_id')->nullable();
            $table->foreign('packing_material_id')->references('id')->on('bulk_packing_materials');

            $table->decimal('weight')->nullable();
            $table->string('weight_unit')->nullable();
            $table->enum('type', ['box', 'plate'])->default('box');

            // 基础运输费用
            $table->decimal('base_shipping_charge')->nullable();

            // tracking
            $table->string('tracking_no')->nullable();

            // label
            $table->string('label_image_url')->nullable();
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
        Schema::dropIfExists('bulk_outbound_order_delivery_boxes');
    }
}
