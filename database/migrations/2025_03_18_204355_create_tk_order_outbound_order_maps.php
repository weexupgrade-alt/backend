<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateTkOrderOutboundOrderMaps extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('tk_order_outbound_order_maps', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable()->comment('至美通用户 ID');
            $table->unsignedBigInteger('tk_original_order_id')->nullable()->comment('tk订单 ID');
            $table->string('tk_order_id')->comment('tk订单号');
            $table->unsignedBigInteger('outbound_order_id')->comment('至美通出库单 ID');
            $table->string('package_id')->nullable()->comment('包裹 ID');
            $table->jsonb('order_line_item_ids')->nullable()->comment('订单行项目 ID');
            $table->string('shipping_provider_id')->nullable()->comment('物流提供商 ID');
            $table->string('shipping_provider_name')->nullable()->comment('物流提供商名称');
            $table->string('tracking_number')->nullable()->comment('物流单号');
            $table->string('state')->nullable()->comment('状态');
            $table->string('zipto_order_type')->nullable()->comment('订单类型');
            $table->string('split_or_combine_tag')->nullable()->comment('拆分或合并标签');
            $table->timestamps();
            $table->softDeletes();
        });
        // 添加索引
        Schema::table('tk_order_outbound_order_maps', function (Blueprint $table) {
            $table->index('user_id', 'tk_order_outbound_order_maps_user_id_index');
            $table->index('tk_original_order_id', 'tk_order_outbound_order_maps_tk_original_order_id_index');
            $table->index('tk_order_id', 'tk_order_outbound_order_maps_tk_order_id_index');
            $table->index('outbound_order_id', 'tk_order_outbound_order_maps_outbound_order_id_index');
            $table->index('state', 'tk_order_outbound_order_maps_state_index');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('tk_order_outbound_order_maps');
    }
}
