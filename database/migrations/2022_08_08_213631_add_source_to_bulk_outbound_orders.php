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
            $table->string('type_backup')->nullable()->after('source')->comment('旧type备份,以后删除');
            if(!\App\Helper::tableIndexExists(Schema::getConnection(), $table, 'source')) {
                $table->index('source');
            }
        });
        // 生成基础数据
        DB::statement("update bulk_outbound_orders set source=type where source is null");
        DB::statement("update bulk_outbound_orders set type_backup=type where type_backup is null");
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
