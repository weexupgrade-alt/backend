<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateSfCommoditiesTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('sf_commodities', function (Blueprint $table) {
            $table->bigIncrements('id')->comment('主键');
            $table->unsignedBigInteger('sf_user_id')->comment('关联 sf_users 表的 id 字段');
            $table->unsignedBigInteger('user_id')->comment('关联 users 表的 id 字段');
            $table->unsignedBigInteger('commodity_id')->comment('至美通商品ID');
            $table->string('transaction_id', 255)->comment('事务ID，去重用');
            $table->string('company_code', 255)->comment('货主编码(由顺丰提供)');
            $table->string('sku_no', 255)->comment('商品编码');
            $table->string('item_name', 512)->comment('商品名称');
            $table->string('state', 255)->comment('商品状态');
            $table->string('description', 255)->nullable()->comment('品牌描述（别名）');
            $table->string('standard_description', 255)->nullable()->comment('物品规格描述');
            $table->string('qc', 2048)->nullable()->comment('质检标准');
            $table->decimal('length', 19, 5)->nullable()->comment('长(更新时不允许修改)');
            $table->decimal('width', 19, 5)->nullable()->comment('宽(更新时不允许修改)');
            $table->decimal('height', 19, 5)->nullable()->comment('高(更新时不允许修改)');
            $table->decimal('weight', 19, 5)->nullable()->comment('重量(更新时不允许修改)');
            $table->string('weight_um', 255)->nullable()->comment('重量单位');
            $table->string('quantity_um', 255)->nullable()->comment('数量单位');
            $table->string('quality_proportion', 255)->nullable()->comment('质检比例');
            $table->string('is_present', 255)->default('N')->comment('是否赠品 Y:是 N:否');
            $table->string('is_virtual_product', 255)->default('N')->comment('是否虚拟产品 Y:是 N:否');
            $table->string('transport_property', 255)->nullable()->comment('运输属性 1: 非禁航 2: 禁航(有报备) 3: 禁航(无报备)');
            $table->string('is_fragile', 255)->default('N')->comment('是否易碎品 Y:是 N:否');
            $table->string('item_class', 255)->nullable()->comment('货品类');
            $table->string('item_style', 255)->nullable()->comment('款号');
            $table->string('item_color', 255)->nullable()->comment('颜色');
            $table->string('item_size', 255)->nullable()->comment('尺码');
            $table->string('english_name', 255)->nullable()->comment('英文名称');
            $table->string('freight_class', 255)->nullable()->comment('商品特性 1-普货 2-带电 3-带磁 4-带液体 5-纯电 6-化妆品 7-其他 8-赠品 9-道具');
            $table->string('battery_type', 255)->nullable()->comment('电池类型');
            $table->string('ean', 255)->nullable()->comment('EAN 商品条形码');
            $table->string('upc', 255)->nullable()->comment('UPC 商品条形码');
            $table->string('gtin', 255)->nullable()->comment('gtin 商品条形码');
            $table->string('storage_temperature', 255)->nullable()->comment('存储温度 1：0度至30度 2：0度至8度 3：10度至15度 4：8度至10度 5：零下18度以下 6：零下60度以下');
            $table->string('transport_temperature', 255)->nullable()->comment('运输温度 1：0度至30度 2：0度至8度 3：10度至15度 4：8度至10度 5：零下18度以下 6：零下60度以下');
            $table->decimal('expiration_date_days', 5, 0)->nullable()->comment('保质期前置天数');
            $table->decimal('shelf_life', 19, 5)->nullable()->comment('有效期天数');
            $table->decimal('qtymin', 19, 5)->nullable()->comment('安全库存数');
            $table->string('lot_template', 255)->nullable()->comment('批次模板 (更新时不允许修改)根据实际业务填写');
            $table->string('serial_num_track_inbound', 255)->default('N')->comment('是否入库扫描序列号 Y:是 N:否 (更新时不允许修改)');
            $table->string('serial_num_track_outbound', 255)->default('N')->comment('是否出库扫描序列号 Y:是 N:否 (更新时不允许修改)');
            $table->string('serial_num_track_inventory', 255)->default('N')->comment('是否库存序列号跟踪 Y:是 N:否 (更新时不允许修改)');
            $table->string('bom_action', 255)->default('N')->comment('是否BOM主件 Y:是 N:否 (更新时不允许修改)');
            $table->string('item_classify1', 255)->nullable()->comment('商品一级分类');
            $table->string('item_classify2', 255)->nullable()->comment('商品二级分类');
            $table->string('item_classify3', 255)->nullable()->comment('商品三级分类');
            $table->string('user_def1', 512)->nullable()->comment('预留字段1');
            $table->string('user_def2', 512)->nullable()->comment('预留字段2');
            $table->string('user_def3', 512)->nullable()->comment('预留字段3');
            $table->string('user_def4', 512)->nullable()->comment('预留字段4');
            $table->string('user_def5', 512)->nullable()->comment('预留字段5');
            $table->string('user_def6', 512)->nullable()->comment('预留字段6');
            $table->string('user_def7', 512)->nullable()->comment('商品税率');
            $table->string('user_def8', 512)->nullable()->comment('预留字段8');
            $table->string('user_def9', 512)->nullable()->comment('预留字段9');
            $table->string('user_def10', 512)->nullable()->comment('预留字段10');
            $table->string('user_def11', 512)->nullable()->comment('预留字段11');
            $table->string('user_def12', 512)->nullable()->comment('预留字段12');
            $table->string('user_def13', 512)->nullable()->comment('预留字段13');
            $table->string('user_def14', 512)->nullable()->comment('预留字段14');
            $table->string('user_def15', 512)->nullable()->comment('预留字段15');
            $table->string('user_def16', 512)->nullable()->comment('预留字段16');
            $table->string('user_def17', 512)->nullable()->comment('预留字段17');
            $table->string('user_def18', 512)->nullable()->comment('预留字段18');
            $table->string('user_def19', 512)->nullable()->comment('预留字段19');
            $table->string('user_def20', 512)->nullable()->comment('预留字段20');
            $table->string('user_def21', 512)->nullable()->comment('预留字段21');
            $table->string('user_def22', 512)->nullable()->comment('预留字段22');
            $table->string('barcode1', 255)->nullable()->comment('条码1');
            $table->string('barcode2', 255)->nullable()->comment('条码2');
            $table->string('barcode3', 255)->nullable()->comment('条码3');
            $table->string('barcode4', 255)->nullable()->comment('条码4');
            $table->string('barcode5', 255)->nullable()->comment('条码5');
            $table->string('item_category1', 255)->nullable()->comment('商品种类1');
            $table->string('item_category2', 255)->nullable()->comment('商品种类2');
            $table->string('item_category3', 255)->nullable()->comment('商品种类3');
            $table->string('item_category4', 255)->nullable()->comment('商品种类4');
            $table->string('item_category5', 255)->nullable()->comment('商品种类5');
            $table->string('item_category6', 255)->nullable()->comment('商品种类6');
            $table->string('item_category7', 255)->nullable()->comment('商品种类7');
            $table->string('item_category8', 255)->nullable()->comment('商品种类8');
            $table->string('item_category9', 255)->nullable()->comment('商品种类9');
            $table->string('item_category10', 255)->nullable()->comment('商品种类10');
            $table->string('ori_country', 512)->nullable()->comment('原产国');
            $table->string('default_vendor_id', 512)->nullable()->comment('默认供应商编号');
            $table->string('inv_uom', 512)->nullable()->comment('库存单位');
            $table->string('storage_temp_type', 512)->nullable()->comment('存储温度类型');
            $table->string('is_import', 255)->nullable()->comment('是否进口货Y：是，N：否');
            $table->integer('storage_layers_per_pallet')->nullable()->comment('仓储每板层数');
            $table->integer('storage_cases_per_layer')->nullable()->comment('仓储每层箱数');
            $table->integer('storage_cases_per_pallet')->nullable()->comment('仓储每板箱数');
            $table->string('shelf_life_ind', 255)->nullable()->comment('是否保质期管理Y：是，N：否');
            $table->string('shelf_life_type', 255)->nullable()->comment('保质期管理类型');
            $table->string('shelf_life_buf_days', 255)->nullable()->comment('计算过期日期起点设置');
            $table->string('near_validity_days', 255)->nullable()->comment('过期预警天数');
            $table->string('in_life_days', 255)->nullable()->comment('可收货有效期天数');
            $table->string('out_life_days', 255)->nullable()->comment('可发货有效期天数');
            $table->string('shelf_life_month', 255)->nullable()->comment('保质期前置月份数');
            $table->string('remark', 512)->nullable()->comment('备注');
            $table->string('approval_number', 255)->nullable()->comment('批准文号');
            $table->string('manufacturer', 255)->nullable()->comment('生产厂家');
            $table->string('is_high_value', 255)->nullable()->comment('是否高价值Y：是，N：否');
            $table->string('seller_no', 255)->nullable()->comment('卖家编号');
            $table->decimal('reg_gross_weight', 19, 5)->nullable()->comment('注册商品毛重(kg)');
            $table->decimal('reg_sku_length', 19, 5)->nullable()->comment('注册商品长(cm)');
            $table->decimal('reg_sku_width', 19, 5)->nullable()->comment('注册商品宽(cm)');
            $table->decimal('reg_sku_high', 19, 5)->nullable()->comment('注册商品高(cm)');
            $table->integer('include_package')->nullable()->comment('是否带物流包装1 是2 否');
            $table->integer('with_battery')->nullable()->comment('是否带电1 是2 否');
            $table->string('assembly_use_code', 255)->nullable()->comment('组合商品用途 GENERAL 通用 PREPACKING 预包 PROCESSING 加工 DISASSEMBLE 拆解');
            $table->string('technical_size', 255)->nullable()->comment('国标/国际码');
            $table->string('sku_file_list', 512)->nullable()->comment('商品文件列表');
            $table->integer('active_flag')->nullable()->comment('商品使用标识 1 启用 2 禁用');
            $table->string('length_picture_list', 512)->nullable()->comment('长图片');
            $table->decimal('price', 8, 2)->nullable()->comment('价格');
            $table->jsonb('containers')->nullable()->comment('商品包装信息');
            $table->timestamps();
            $table->softDeletes();
        });

        // 添加索引
        Schema::table('sf_commodities', function (Blueprint $table) {
            $table->index('sf_user_id', 'sf_commodities_sf_user_id');
            $table->index('user_id', 'sf_commodities_user_id');
            $table->index('commodity_id', 'sf_commodities_commodity_id');
            $table->index('transaction_id', 'sf_commodities_transaction_id');
            $table->index('company_code', 'sf_commodities_company_code');
            $table->index('sku_no', 'sf_commodities_sku_no');
            $table->index('item_name', 'sf_commodities_item_name');
            $table->index('state', 'sf_commodities_state');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public
    function down()
    {
        Schema::dropIfExists('sf_commodities');
    }
}
