<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateRobotOrderJobTasks extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('robot_order_job_tasks', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('job_id')->index()->comment('关联作业ID');
            $table->unsignedBigInteger('warehouse_id')->index()->comment('所属仓库编号');
            $table->unsignedBigInteger('container_id')->index()->comment('储位ID');
            $table->string('storage_area')->index()->comment('区域类型');
            $table->unsignedInteger('user_id')->index()->comment('用户ID');
            $table->unsignedBigInteger('commodity_id')->index()->comment('商品ID');
            $table->unsignedBigInteger('orderable_id')->index()->comment('关联订单ID');
            $table->string('orderable_type')->index()->comment('关联订单类型');
            $table->string('order_sn')->comment('关联订单SN');
            $table->string('order_line_id')->nullable()->comment('任务相关的订单行号');
            $table->string('order_task_id')->nullable()->comment('与任务相关的订单任务标识符');
            $table->enum('state', ['CREATED','HOLD','PROCESSING','COMPLETED','DELETED','FAILED','CANCELED'])->comment('任务状态');
            $table->string('cust_owner')->comment('客户或客户标识符');
            $table->string('site_id')->nullable()->comment('上架作业的站点标识');
            $table->enum('task_status', ['COMPLETED','CANCELLED'])->nullable()->comment('任务状态');
            $table->enum('task_type', ['PICK','PACK'])->comment('正在执行的任务类型');
            $table->unsignedInteger('task_sequence')->default(0);
            $table->unsignedInteger('task_sub_sequence')->default(0);
            $table->unsignedInteger('task_travel_priority')->default(0);
            $table->string('task_location')->comment('仓库位置');
            $table->string('task_zone')->nullable()->comment('仓库区域');
            $table->string('task_work_area')->nullable()->comment('仓库工作区域');
            $table->unsignedInteger('task_qty')->nullable()->comment('任务数量');
            $table->unsignedInteger('exec_qty')->nullable()->comment('拣选数量');
            $table->string('exec_user')->nullable()->comment('完成任务的用户');
            $table->dateTime('exec_date')->nullable()->comment('完成的日期');
            $table->string('exec_robot')->nullable()->comment('完成任务的机器人');
            $table->enum('execption_code', ['SHORT','TOTEFULL'])->nullable()->comment('拣选异常代码');
            $table->string('execption_reason')->nullable()->comment('CODE为SHORT时额外参数');
            $table->string('item_no')->index()->comment('商品编码SKU');
            $table->string('item_upc')->index()->comment('商品barcode');
            $table->string('item_desc')->nullable()->comment('物品描述');
            $table->string('item_style')->nullable()->comment('物品样式');
            $table->string('item_color')->nullable()->comment('物品颜色');
            $table->string('item_size')->nullable()->comment('物品大小');
            $table->decimal('item_length', 10, 2)->nullable()->comment('物品长');
            $table->decimal('item_width', 10, 2)->nullable()->comment('物品宽');
            $table->decimal('item_height', 10, 2)->nullable()->comment('物品高');
            $table->decimal('item_weight', 10, 2)->nullable()->comment('物品重量');
            $table->string('item_image_url')->nullable()->comment('物品的图像URL');
            $table->string('lot_no')->nullable()->comment('物品的批号');
            $table->boolean('capture_lot_no')->nullable()->comment('是否在拣选过程中捕获批号');
            $table->string('serial_no')->nullable()->comment('物品的序列号');
            $table->boolean('capture_serial_no')->nullable()->comment('是否在拣选过程中捕获序列号');
            $table->unsignedInteger('capture_serial_no_qty')->nullable()->comment('需要捕获的序列号数量');
            $table->string('exec_barcode')->nullable()->comment('用于确认拣选的物品的条形码的值');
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
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('robot_order_job_tasks');
    }
}
