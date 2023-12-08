<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateRobotTotesTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('robot_totes', function (Blueprint $table) {
            $table->id();
            $table->string('tote_sn')->index()->unique()->comment('料箱编号');
            $table->unsignedBigInteger('type_id')->index()->comment('料箱类型ID');
            $table->unsignedBigInteger('warehouse_id')->index()->comment('所属仓库编号');
            $table->boolean('active')->comment('是否启用');
            $table->boolean('occupied')->default(false)->comment('是否被占用');
            $table->string('description')->nullable()->comment('料箱描述');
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
        Schema::dropIfExists('robot_totes');
    }
}
