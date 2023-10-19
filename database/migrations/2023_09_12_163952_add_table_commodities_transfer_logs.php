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
     * @deprecated 此表已废弃
     */
    public function up()
    {
        Schema::create('commodities_transfer_logs', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('type', 255)->comment('类型（ 下架/上架）');
            $table->foreignId('commodities_transfer_id')->comment('主表ID')->constrained('commodities_transfer');
            $table->integer('count')->comment('数量');
            $table->json('meta');
            $table->softDeletes();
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
        Schema::dropIfExists('commodities_transfer_logs');
    }
};
