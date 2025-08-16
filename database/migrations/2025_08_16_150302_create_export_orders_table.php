<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateExportOrdersTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('export_orders', function (Blueprint $table) {
            $table->bigIncrements('id'); // 主键，自增
            $table->unsignedBigInteger('task_id')->index()->comment('关联 backend-task 表的 ID');
            $table->json('order_ids')->comment('订单 ID 集合，JSON 格式，每条存 1000 个');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('export_orders');
    }
}
