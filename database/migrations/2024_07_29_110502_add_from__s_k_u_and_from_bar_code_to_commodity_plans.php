<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddFromSKUAndFromBarCodeToCommodityPlans extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('commodity_plans', function (Blueprint $table) {
            $table->string('from_SKU')->nullable()->index()->comment('来源 SKU');
            $table->string('from_barCode')->nullable()->index()->comment('来源 barCode');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('commodity_plans', function (Blueprint $table) {
            $table->dropColumn('from_SKU');
            $table->dropColumn('from_barCode');
        });
    }
}
