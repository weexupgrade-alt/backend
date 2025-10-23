<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// @codingStandardsIgnoreStart
return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('channels_remote_extra_table', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('key')->comment('渠道key');
            $table->bigInteger('warehouse_id')->nullable()->comment('对应仓库，可以为null，为null的话按系统逻辑则是全仓库通用');
            $table->jsonb('remote_extra')->comment('偏远地区邮编分区表，json格式');
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('channels_remote_area_table', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('key')->comment('渠道key');
            $table->jsonb('remote_area')->comment('偏远地区邮编表，json格式');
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
        Schema::dropIfExists('channels_remote_extra_table');
        Schema::dropIfExists('channels_remote_area_table');
    }
};
// @codingStandardsIgnoreEnd
