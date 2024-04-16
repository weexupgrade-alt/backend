<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class CreateV2Commodities extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('v2_commodities', function (Blueprint $table) {
            $table->bigIncrements('id')->comment('ID');
            $table->string('data_type', 50)->comment('类型:小包/大宗/通用三种类型');
            $table->string('SKU')->nullable()->comment('SKU');
            $table->string('barCode')->nullable()->comment('barCode');
            $table->string('declareEnglishName')->nullable()->comment('申报英文名称');
            $table->string('declareChineseName')->nullable()->comment('申报中文名称');
            $table->string('description')->nullable()->comment('描述');
            $table->decimal('declareValue')->nullable()->comment('申报价值');
            $table->decimal('weight')->nullable()->comment('重量');
            $table->decimal('length')->nullable()->comment('长');
            $table->decimal('width')->nullable()->comment('宽');
            $table->decimal('height')->nullable()->comment('高');
            $table->string('platformSKU')->nullable()->comment('平台SKU');
            $table->text('platformSKUs')->nullable()->comment('平台SKUs');
            $table->string('hsCode')->nullable()->comment('海关编码');
            $table->string('provenance')->nullable()->comment('原产地');
            $table->boolean('hasBattery')->nullable()->comment('是否含有电池');
            $table->string('state')->default('enabled')->nullable()->comment('状态');
            $table->string('image')->nullable()->comment('图片');
            $table->string('url')->nullable()->comment('网络地址');
            $table->integer('category_id')->nullable()->comment('分类id');
            $table->integer('sorting_count')->default(0)->nullable();
            $table->integer('deprecated_storage_count')->default(0)->nullable()->comment('bulk');
            $table->integer('user_id')->unsigned()->nullable()->comment('客户id');
            $table->integer('lower_than')->nullable()->comment('库存提醒');
            $table->integer('return_scan')->default(0)->nullable()->comment('bulk');
            $table->string('shopify_id', 50)->nullable()->comment('shopify_id-commodity');
            $table->timestamp('merged_at')->nullable()->comment('合并时间');
            $table->bigInteger('merged_commodity_id')->nullable()->comment('被合并产品ID');
            $table->timestamps();
            $table->softDeletes();

            $table->index([
                'data_type',
                'barCode',
                'SKU',
            ]);

            $table->index([
                'data_type',
                'user_id',
                'category_id',
            ]);
        });

        DB::statement('CREATE INDEX v2_commodities_sku_index ON v2_commodities USING gin("SKU" gin_trgm_ops);');
        DB::statement('CREATE INDEX v2_commodities_barCode_index ON v2_commodities USING gin("barCode" gin_trgm_ops);');
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('v2_commodities');
    }
}
