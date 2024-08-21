<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateV2OrderLogistics extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('v2_order_logistics', function (Blueprint $table) {
            $table->id();
            $table->morphs('orderable');
            $table->index(['orderable_id', 'orderable_type']);
            $table->string('channel')->index()->comment('渠道');
            $table->string('channel_key')->index()->comment('渠道 key');
            $table->string('city')->nullable()->comment('市');
            $table->string('state')->nullable()->comment('州');
            $table->string('country')->nullable()->comment('国家');
            $table->string('country_code')->nullable()->comment('国家代码');
            $table->string('postal_code')->nullable()->comment('邮编');
            $table->string('time_zone')->nullable()->comment('事件时区（标准时区标识：America/New_York）');
            $table->string('event_time')->nullable()->index()->comment('事件时间（UTC，格式为 Y-m-d H:i:s）');
            $table->string('event_code')->nullable()->comment('事件代码');
            $table->string('event_description')->nullable()->comment('事件描述');
            $table->string('event_cn_description')->nullable()->comment('事件中文描述');
            $table->softDeletes();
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
        Schema::dropIfExists('v2_order_logistics');
    }
}
