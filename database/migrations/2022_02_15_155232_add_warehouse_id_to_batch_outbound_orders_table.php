<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddWarehouseIdToBatchOutboundOrdersTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('batch_outbound_orders', function (Blueprint $table) {
            $table->integer('warehouse_id')->default(0)->after('state');
            $indexBaseName = 'warehouse_id';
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
        Schema::table('batch_outbound_orders', function (Blueprint $table) {
            $table->dropColumn('warehouse_id');
            $table->dropIndex(['warehouse_id']);
        });
    }
}
