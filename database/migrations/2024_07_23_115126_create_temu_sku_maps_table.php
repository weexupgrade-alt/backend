<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateTemuSkuMapsTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('temu_sku_maps', function (Blueprint $table) {
            $table->bigIncrements('id')->comment('主键');
            $table->bigInteger('user_id')->comment('user_id');
            $table->json('skus')->comment('在temu售卖的至美通商品sku');
            $table->string('cw_custom_code')->comment('货主code');
            $table->string('cw_access_token')->comment('货主token');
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
        Schema::dropIfExists('temu_sku_maps');
    }
}
