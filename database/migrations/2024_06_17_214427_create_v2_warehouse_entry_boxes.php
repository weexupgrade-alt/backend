<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateV2WarehouseEntryBoxes extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('v2_warehouse_entry_boxes', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('data_type', 50)->comment('类型:小包/大宗/通用三种类型');
            $table->string('boxId');
            $table->bigInteger('entry_id')->index();
            $table->string('state')->default('waiting_check');
            //时间字段
            $table->timestamps();

            //大宗字段
            $table->bigInteger('order_id')->nullable();
            $table->decimal('weight', 8, 2)->default(0)->comment('重量');
            $table->decimal('length', 8, 2)->default(0)->comment('长');
            $table->decimal('width', 8, 2)->default(0)->comment('宽');
            $table->decimal('height', 8, 2)->default(0)->comment('高');

            //外键
            $table->foreign('entry_id')->references('id')->on('v2_warehouse_entries');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('v2_warehouse_entry_boxes');
    }
}
