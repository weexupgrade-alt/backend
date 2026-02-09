<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddSupportFlagsToWarehouseShippingChannelsTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('warehouse_shipping_channels', function (Blueprint $table) {
            if (!Schema::hasColumn('warehouse_shipping_channels', 'is_support_outbound_create')) {
                $table->boolean('is_support_outbound_create')->default(true)->comment('是否支持出库单创建');
            }
            if (!Schema::hasColumn('warehouse_shipping_channels', 'is_support_return_create')) {
                $table->boolean('is_support_return_create')->default(true)->comment('是否支持退件单创建');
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
        Schema::table('warehouse_shipping_channels', function (Blueprint $table) {
            if (Schema::hasColumn('warehouse_shipping_channels', 'is_support_outbound_create')) {
                $table->dropColumn('is_support_outbound_create');
            }
            if (Schema::hasColumn('warehouse_shipping_channels', 'is_support_return_create')) {
                $table->dropColumn('is_support_return_create');
            }
        });
    }
}
