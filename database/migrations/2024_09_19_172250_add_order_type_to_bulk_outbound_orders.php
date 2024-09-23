<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class AddOrderTypeToBulkOutboundOrders extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        \App\Helper::closePostgresTimeout();
        Schema::table('bulk_outbound_orders', function (Blueprint $table) {
            $table->string('order_type')->nullable()->index();
        });

        // 设置 order_type 的值为原来的 type
        DB::statement("update bulk_outbound_orders set order_type = type where order_type is null");
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('bulk_outbound_orders', function (Blueprint $table) {
            $table->dropColumn('order_type');
        });
    }
}
