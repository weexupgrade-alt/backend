<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddToteTypeToTableHybridPickingOrderJob extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('hybrid_picking_order_jobs', function (Blueprint $table) {
            $table->string('tote_type')->nullable()->index()->comment('料箱类型');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('hybrid_picking_order_jobs', function (Blueprint $table) {
            $table->dropColumn('tote_type');
        });
    }
}
