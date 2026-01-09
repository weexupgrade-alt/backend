<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateLabelChangeLogsTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('label_change_logs', function (Blueprint $table) {
            $table->id();
            $table->string('orderable_type')->index()->comment('订单类型');
            $table->unsignedBigInteger('orderable_id')->index()->comment('订单 ID');
            $table->string('change_type')->index()->comment('变更类型:getlabel/获取 label,watermark/打水印');
            $table->index(['orderable_type', 'orderable_id']);
            $table->string('label_md5')->nullable()->comment('包含 label MD5 信息的文件后缀');
            $table->string('label_image_url')->nullable()->comment('label url');
            $table->timestamps();
            $table->softDeletes();
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('label_change_logs');
    }
}
