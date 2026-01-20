<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateHybridPickingWallCellsTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('hybrid_picking_wall_cells', function (Blueprint $table) {
            $table->unsignedBigInteger('id')->primary()->comment('主键ID');
            $table->unsignedBigInteger('wall_id')->comment('分拣墙ID');
            $table->unsignedBigInteger('warehouse_id')->comment('仓库ID');
            $table->string('name')->comment('分拣墙格子名称');
            $table->unsignedBigInteger('current_job_id')->nullable()->comment('当前作业ID');
            $table->timestamps();
            $table->softDeletes();
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('hybrid_picking_wall_cells');
    }
}
