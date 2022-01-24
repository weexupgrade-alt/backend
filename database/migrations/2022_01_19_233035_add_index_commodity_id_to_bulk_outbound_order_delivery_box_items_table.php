<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddIndexCommodityIdToBulkOutboundOrderDeliveryBoxItemsTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('bulk_outbound_order_delivery_box_items', function (Blueprint $table) {
            $indexBaseName = 'commodity_id';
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
        Schema::table('bulk_outbound_order_delivery_box_items', function (Blueprint $table) {
            $table->dropIndex(['commodity_id']);
        });
    }
}
