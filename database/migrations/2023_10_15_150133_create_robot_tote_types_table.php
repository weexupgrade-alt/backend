<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateRobotToteTypesTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('robot_tote_types', function (Blueprint $table) {
            $table->id();
            $table->string('name')->comment('料箱分类名称');
            $table->decimal('outer_length', 10, 2)->comment('料箱自身长');
            $table->decimal('outer_width', 10, 2)->comment('料箱自身宽');
            $table->decimal('outer_height', 10, 2)->comment('料箱自身高');
            $table->tinyInteger('bin_count')->comment('料箱分格数');
            $table->decimal('inner_length',10,2)->comment('分格内部长');
            $table->decimal('inner_width',10,2)->comment('分格内部宽');
            $table->decimal('inner_height',10,2)->comment('分格内部高');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('robot_tote_types');
    }
}
