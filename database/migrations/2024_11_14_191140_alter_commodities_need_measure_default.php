<?php
// phpcs:ignoreFile

use App\Commodity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AlterCommoditiesNeedMeasureDefault extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('commodities', function (Blueprint $table) {
            $table->boolean('need_measure')->default(true)->comment('是否需要测量(全仓库首次上架)')->change();
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('commodities', function (Blueprint $table) {
            $table->boolean('need_measure')->default(false)->comment('是否需要测量')->change();
        });
    }
}
