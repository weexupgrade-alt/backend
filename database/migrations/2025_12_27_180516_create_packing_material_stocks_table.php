<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * 该表用于记录包材在各个仓库的库存数量
     */
    public function up(): void
    {
        Schema::create('packing_material_stocks', function (Blueprint $table) {
            $table->bigIncrements('id');
            // 关联 packing_materials 表，包材
            $table->unsignedBigInteger('packing_material_id')->comment('包材ID');
            // 关联 warehouses 表，仓库
            $table->unsignedBigInteger('warehouse_id')->comment('仓库ID');
            // 默认 0，表示该仓库中该材料的当前库存
            $table->integer('quantity')->default(0)->comment('默认 0，当前库存');
            // 记录最后一次更新该库存记录的用户 ID，可为空
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['packing_material_id', 'warehouse_id'], 'uniq_material_warehouse');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('packing_material_stocks');
    }
};

