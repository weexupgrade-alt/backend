<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddEnglishNameToPackingMaterialsTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('packing_materials', function (Blueprint $table) {
            // 添加英文名称字段
            $table->string('english_name')->nullable()->after('name');
            // 重命名name字段为chinese_name
            $table->renameColumn('name', 'chinese_name');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('packing_materials', function (Blueprint $table) {
            // 移除英文名称字段
            $table->dropColumn('english_name');
            // 将chinese_name改回name
            $table->renameColumn('chinese_name', 'name');
        });
    }
}
