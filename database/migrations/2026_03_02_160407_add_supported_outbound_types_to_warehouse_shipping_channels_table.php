<?php
// phpcs:ignoreFile

use App\OutboundOrder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddSupportedOutboundTypesToWarehouseShippingChannelsTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('warehouse_shipping_channels', function (Blueprint $table) {
            $table->json('supported_outbound_types')->default(
                json_encode([
                    OutboundOrder::TYPE_OUTBOUND_ORDER,
                    OutboundOrder::TYPE_CUSTOMER_LABEL,
                    OutboundOrder::TYPE_BILL_TO_THIRD,
                    OutboundOrder::TYPE_TRANSFER,
                ])
            )->after('is_support_return_create')->comment('支持的出库单类型');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('warehouse_shipping_channels', function (Blueprint $table) {
            $table->dropColumn('supported_outbound_types');
        });
    }
}
