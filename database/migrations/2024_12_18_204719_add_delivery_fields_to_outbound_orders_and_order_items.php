<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddDeliveryFieldsToOutboundOrdersAndOrderItems extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('outbound_orders', function (Blueprint $table) {
            $table->string('warehouse_code')->nullable()->comment('仓库编码，批量中转有填写');
            $table->string('reference_1')->nullable()->comment('参考信息1');
            $table->string('reference_2')->nullable()->comment('参考信息2');
            $table->string('third_part_order_id')->nullable()->comment('第三方订单id，批量创建订单时会填写');
            $table->string('packing_slip_url')->nullable()->comment('箱唛文件');
            $table->string('bill_of_landing')->nullable()->comment('提货单');
            $table->tinyInteger('sub_box_type')->nullable()->comment('分箱类型');
            $table->json('ship_from')->nullable()->comment('三方直连的发货人信息');
            $table->tinyInteger('custom_channel')->nullable()->comment('是否自提 0=不是  1=是');
        });

        Schema::table('order_items', function (Blueprint $table) {
            $table->string('new_barcode')->nullable()->comment('新条码');
        });

       // 按照上面的要求对表进行修改
       Schema::rename('outbound_order_delivery_boxes', 'outbound_order_boxes');
       Schema::table('outbound_order_boxes', function (Blueprint $table) {
            $table->unsignedBigInteger('order_id')->nullable()->comment('订单id');
       });

       Schema::rename('outbound_order_delivery_box_items', 'outbound_order_box_items');

       Schema::rename('outbound_order_delivery_temp_boxes', 'outbound_order_temp_boxes');
       Schema::table('outbound_order_temp_boxes', function (Blueprint $table) {
            $table->unsignedBigInteger('order_id')->nullable()->comment('订单id');
            $table->dropColumn('delivery_id');
       });

       Schema::rename('outbound_order_delivery_temp_items', 'outbound_order_temp_items');
       Schema::table('outbound_order_temp_items', function (Blueprint $table) {
            $table->unsignedBigInteger('order_id')->nullable()->comment('订单id');
            $table->dropColumn('delivery_id');
       });
       Schema::rename('outbound_order_delivery_item_new_barcodes', 'outbound_order_item_new_barcodes');
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('outbound_orders', function (Blueprint $table) {
            $table->dropColumn([
                'warehouse_code',
                'reference_1',
                'reference_2',
                'third_part_order_id',
                'packing_slip_url',
                'bill_of_landing',
                'sub_box_type',
                'ship_from',
                'custom_channel',
            ]);
        });

        Schema::table('order_items', function (Blueprint $table) {
            $table->dropColumn('new_barcode');
        });

        Schema::rename('outbound_order_boxes', 'outbound_order_delivery_boxes');
        Schema::table('outbound_order_delivery_boxes', function (Blueprint $table) {
            $table->dropColumn('order_id');
        });

        Schema::rename('outbound_order_box_items', 'outbound_order_delivery_box_items');

        Schema::rename('outbound_order_temp_boxes', 'outbound_order_delivery_temp_boxes');
        Schema::table('outbound_order_delivery_temp_boxes', function (Blueprint $table) {
            $table->dropColumn('order_id');
            $table->unsignedBigInteger('delivery_id')->nullable()->comment('发货id');
        });

        Schema::rename('outbound_order_temp_items', 'outbound_order_delivery_temp_items');
        Schema::table('outbound_order_delivery_temp_items', function (Blueprint $table) {
            $table->dropColumn('order_id');
            $table->unsignedBigInteger('delivery_id')->nullable()->comment('发货id');
        });
        Schema::rename('outbound_order_item_new_barcodes', 'outbound_order_delivery_item_new_barcodes');
    }
}
