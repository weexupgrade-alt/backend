<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateCommodityChangeLogs extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('commodity_change_logs', function (Blueprint $table) {
            $table->id();
            $table->string('data_type', 50)->comment('类型:小包/commodity,大宗/bulk_commodity')->index();
            $table->bigInteger('commodity_id')->comment('产品id')->index();
            $table->string('user_type')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->text('url')->nullable()->index();
            $table->ipAddress('ip_address')->nullable();
            $table->string('user_agent')->nullable();
            $table->string('old_SKU')->nullable()->comment('old SKU');
            $table->string('new_SKU')->nullable()->comment('new SKU');
            $table->string('old_barCode')->nullable()->comment('old barCode');
            $table->string('new_barCode')->nullable()->comment('new barCode');
            $table->decimal('old_declareValue')->nullable()->comment('old 申报价值');
            $table->decimal('new_declareValue')->nullable()->comment('new 申报价值');
            $table->decimal('old_weight')->nullable()->comment('old 重量');
            $table->decimal('new_weight')->nullable()->comment('new 重量');
            $table->decimal('old_length')->nullable()->comment('old 长');
            $table->decimal('new_length')->nullable()->comment('new 长');
            $table->decimal('old_width')->nullable()->comment('old 宽');
            $table->decimal('new_width')->nullable()->comment('new 宽');
            $table->decimal('old_height')->nullable()->comment('old 高');
            $table->decimal('new_height')->nullable()->comment('new 高');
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
        Schema::dropIfExists('commodity_change_logs');
    }
}
