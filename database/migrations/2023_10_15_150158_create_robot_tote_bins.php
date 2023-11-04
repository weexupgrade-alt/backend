<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateRobotToteBins extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('robot_tote_bins', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tote_id')->index()->comment('料箱ID');
            $table->unsignedBigInteger('type_id')->index()->comment('料箱类型ID');
            $table->unsignedBigInteger('warehouse_id')->index()->comment('所属仓库编号');
            $table->decimal('inner_length',10,2)->comment('容器内部长');
            $table->decimal('inner_width',10,2)->comment('容器内部宽');
            $table->decimal('inner_height',10,2)->comment('容器内部高');
            $table->string('color')->nullable()->comment('容器颜色');
            $table->string('label_sn')->nullable()->comment('容器标签(LicensePLate)');
            $table->boolean('occupied')->default(false)->comment('是否被占用');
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
        Schema::dropIfExists('robot_tote_bins');
    }
}
