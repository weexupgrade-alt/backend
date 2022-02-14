<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddStateIndexToBatchOutboundOrdersTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('batch_outbound_orders', function (Blueprint $table) {
            $indexBaseName = 'state';
            if (!\App\Helper::tableIndexExists(Schema::getConnection(), $table, $indexBaseName)) {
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
            $table->dropIndex(['state']);
        });
    }
}
