<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddWallCellToHybridPickingOrderJobs extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('hybrid_picking_order_jobs', function (Blueprint $table) {
            $table->string('resort_wall_cell')->nullable()->comment('分拣墙格子');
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
            $table->dropColumn('resort_wall_cell');
        });
    }
}
