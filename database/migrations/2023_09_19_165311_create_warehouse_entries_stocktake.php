<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('warehouse_entries_stocktake', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('status')->comment('状态（等待上架【wait_put】等待打印【wait_print】已打印清单【printed】已上架【finished】）');
            $table->bigInteger('source_id')->comment('来源ID');
            $table->string('source')->comment('来源（头程/退件）');
            $table->string('container_standard')->nullable()->comment('货柜规则');
            $table->boolean('has_live_unloading_charge')->nullable()->default(false)->comment('当场卸柜费');
            $table->bigInteger('user_id')->comment('用户ID');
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
        Schema::dropIfExists('warehouse_entries_stocktake');
    }
};
