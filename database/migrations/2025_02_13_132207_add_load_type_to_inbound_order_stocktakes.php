<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddLoadTypeToInboundOrderStocktakes extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('inbound_order_stocktakes', function (Blueprint $table) {
            $table->string('load_type')->nullable()->index()->comment('整柜装载类型');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('inbound_order_stocktakes', function (Blueprint $table) {
            $table->dropColumn('load_type');
        });
    }
}
