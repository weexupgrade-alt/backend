<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateWarehouseCommodityTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('warehouse_commodities', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('warehouse_id')->index()->comment('仓库ID');
            $table->unsignedBigInteger('commodity_id')->index()->comment('产品ID');
            $table->timestamps();
            $table->softDeletes();

            // 唯一性约束（避免重复关联）
            $table->unique(['warehouse_id', 'commodity_id']);

        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('warehouse_commodities');
    }
}
