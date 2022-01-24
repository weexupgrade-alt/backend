<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddIndexDeliveryIdToBulkOutboundOrderDeliveryBoxesTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('bulk_outbound_order_delivery_boxes', function (Blueprint $table) {
            $indexBaseName = 'delivery_id';
            if(!\App\Helper::tableIndexExists(Schema::getConnection(), $table, $indexBaseName)) {
                $table->index($indexBaseName);
            }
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
            $table->dropIndex(['delivery_id']);
        });
    }
}
