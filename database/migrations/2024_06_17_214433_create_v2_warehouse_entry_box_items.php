<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateV2WarehouseEntryBoxItems extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('v2_warehouse_entry_box_items', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('data_type', 50)->comment('类型:小包/大宗/通用三种类型');
            $table->bigInteger('commodity_id')->index();
            $table->bigInteger('box_id')->index();
            $table->string('state')->nullable();
            $table->integer('count');
            $table->integer('mounted_count')->default(0);
            $table->integer('real_count')->default(0);
            $table->integer('unqualified_count')->default(0);
            //时间字段
            $table->timestamps();

            //大宗字段
            $table->dateTime('put_on_at')->nullable()->comment("上架时间");;

            $table->foreign('commodity_id')->references('id')->on('v2_commodities');
            $table->foreign('box_id')->references('id')->on('v2_warehouse_entry_boxes');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('v2_warehouse_entry_box_items');
    }
}
