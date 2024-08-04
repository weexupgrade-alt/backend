<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class CreateUniqueCommodities extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        // 复制产品表结构
        DB::statement('CREATE TABLE unique_commodities (LIKE v2_commodities INCLUDING INDEXES);');

        // 删除 data_type 字段，设置 barCode,SKU 为 unique
        Schema::table('unique_commodities', function (Blueprint $table) {
            $table->dropColumn('data_type');
            // 因为还存在不同用户 SKU、barCode 冲突的数据所以暂时去掉这两个字段的 unique 校验
            // $table->unique(['barCode']);
            // $table->unique(['SKU']);
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('unique_commodities');
    }
}
