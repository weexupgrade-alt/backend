<?php
// phpcs:ignoreFile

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
        Schema::create('channels_price_table', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('key')->comment('渠道key');
            $table->bigInteger('warehouse_id')->nullable()->default(null)->comment('对应仓库，可以为null，为null的话按系统逻辑则是全仓库通用');
            $table->jsonb('price_table')->comment('价格表，json格式');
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
        Schema::dropIfExists('channels_price_table');
    }
};
