<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddDimensionInfoToBulkOutboundOrderDeliveryBoxes extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('bulk_outbound_order_delivery_boxes', function (Blueprint $table) {
            $table->json('dimension_info')->nullable()->comment('尺寸信息');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('bulk_outbound_order_delivery_boxes', function (Blueprint $table) {
            $table->dropColumn('dimension_info');
        });
    }
}
