<?php
// phpcs:ignoreFile
// 该数据表目前直接复制机器人拣货作业子任务表「为后期和机器人拣货作业合并减少阻力」

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateOutboundOrderJobTasksTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('outbound_order_job_tasks', function (Blueprint $table) {
            $table->id();
            // 核心关联字段
            $table->unsignedBigInteger('job_id')->index()->comment('关联作业ID');
            $table->unsignedBigInteger('warehouse_id')->index()->comment('所属仓库编号');
            $table->unsignedBigInteger('container_id')->index()->comment('储位ID');
            $table->string('storage_area')->index()->comment('区域类型');
            $table->unsignedBigInteger('user_id')->index()->comment('用户ID');
            $table->unsignedBigInteger('commodity_id')->index()->comment('商品ID');

            // 订单关联字段
            $table->unsignedBigInteger('orderable_id')->index()->comment('关联订单ID');
            $table->string('orderable_type')->index()->comment('关联订单类型');
            $table->string('order_sn')->comment('关联订单SN');
            $table->string('order_line_id')->nullable()->comment('任务相关的订单行号');
            $table->string('order_task_id')->nullable()->comment('订单任务标识符');

            // 状态相关字段
            $table->string('state')->comment('任务状态');
            $table->string('cust_owner')->comment('客户或客户标识符');
            $table->string('site_id')->nullable()->comment('上架作业站点标识');
            $table->enum('task_status', ['COMPLETED','CANCELLED'])->nullable()->comment('任务状态');
            $table->enum('task_type', ['PICK','PACK'])->comment('正在执行的任务类型');

            // 任务执行参数
            $table->unsignedInteger('task_sequence')->default(0);
            $table->unsignedInteger('task_sub_sequence')->default(0);
            $table->unsignedInteger('task_travel_priority')->default(0);
            $table->string('task_location')->comment('仓库位置');
            $table->string('task_zone')->nullable()->comment('仓库区域');
            $table->string('task_work_area')->nullable()->comment('工作区域');
            $table->unsignedInteger('task_qty')->nullable()->comment('任务数量');

            // 执行记录字段
            $table->unsignedInteger('exec_qty')->nullable()->comment('拣选数量');
            $table->string('exec_user')->nullable()->comment('完成任务的用户');
            $table->dateTime('exec_date')->nullable()->comment('完成的日期');
            $table->string('exec_robot')->nullable()->comment('完成任务的机器人');
            $table->string('execption_code')->nullable()->comment('拣选异常代码');
            $table->string('execption_reason')->nullable()->comment('CODE为SHORT时额外参数');

            // 商品信息
            $table->string('item_no')->index()->comment('商品编码SKU');
            $table->string('item_upc')->index()->comment('商品barcode');
            $table->string('item_desc')->nullable()->comment('物品描述');
            $table->string('item_style')->nullable()->comment('物品样式');
            $table->string('item_color')->nullable()->comment('物品颜色');
            $table->string('item_size')->nullable()->comment('物品大小');

            // 商品规格
            $table->decimal('item_length', 10, 2)->nullable()->comment('物品长');
            $table->decimal('item_width', 10, 2)->nullable()->comment('物品宽');
            $table->decimal('item_height', 10, 2)->nullable()->comment('物品高');
            $table->decimal('item_weight', 10, 2)->nullable()->comment('物品重量');
            $table->string('item_image_url')->nullable()->comment('物品的图像URL');

            // 批次管理
            $table->string('lot_no')->nullable()->comment('物品批号');
            $table->boolean('capture_lot_no')->nullable()->comment('是否在拣选过程中捕获批号');
            $table->string('serial_no')->nullable()->comment('物品的序列号');
            $table->boolean('capture_serial_no')->nullable()->comment('是否在拣选过程中捕获序列号');
            $table->unsignedInteger('capture_serial_no_qty')->nullable()->comment('需要捕获的序列号数量');
            $table->string('exec_barcode')->nullable()->comment('用于确认拣选的物品的条形码的值');

            // 自定义字段
            $table->string('custom_1')->nullable();
            $table->string('custom_2')->nullable();
            $table->string('custom_3')->nullable();
            $table->string('custom_4')->nullable();
            $table->string('custom_5')->nullable();
            $table->string('custom_6')->nullable();
            $table->string('custom_7')->nullable();
            $table->string('custom_8')->nullable();
            $table->string('custom_9')->nullable();
            $table->string('custom_10')->nullable();

            // 状态标记
            $table->boolean('order_completed')->default(false)->comment('对应出库单是否已经分拣完成');
            $table->unsignedBigInteger('scan_user_id')->nullable()->comment('扫描管理员ID');

            // 时间戳
            $table->timestamps();
            $table->softDeletes();
        });


        Schema::table('outbound_order_job_tasks', function (Blueprint $table) {
            $table->index(['order_completed', 'state'], 'outbound_order_job_tasks_order_completed_state_index');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('outbound_order_job_tasks');
    }
}
