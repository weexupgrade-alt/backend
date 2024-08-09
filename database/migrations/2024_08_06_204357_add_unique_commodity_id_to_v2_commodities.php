<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddUniqueCommodityIdToV2Commodities extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('v2_commodities', function (Blueprint $table) {
            $table->bigInteger('unique_commodity_id')->nullable()->index()->comment('唯一产品表对应的id');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('v2_commodities', function (Blueprint $table) {
            $table->dropColumn('unique_commodity_id');
        });
    }
}
