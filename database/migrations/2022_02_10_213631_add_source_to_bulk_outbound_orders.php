<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddSourceToBulkOutboundOrders extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('bulk_outbound_orders', function (Blueprint $table) {
            $table->string('source')->nullable()->after('type')->comment('订单来源');
            if(!\App\Helper::tableIndexExists(Schema::getConnection(), $table, 'source')) {
                $table->index('source');
            }
        });
        // 生成基础数据
        DB::statement("update bulk_outbound_orders set source=type");
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('bulk_outbound_orders', function (Blueprint $table) {
            $table->dropIndex(['source']);
            $table->dropColumn('source');
        });
    }
}
