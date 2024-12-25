<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('messages', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('template')->comment('模版编号');
            $table->jsonb('content')->comment('消息主体内容填充数据');
            $table->bigInteger('recipient_id')->comment('接收方ID');
            $table->string('recipient_type', 10)->comment('接收对象');
            $table->bigInteger('warehouse_id')->nullable()->comment('仓库id');
            $table->string('namespace')->nullable()->comment('消息分组');
            $table->string('status', 50)->default('unread')->comment('状态：未读 unread、已读 read，默认未读 unread');
            $table->dateTime('read_at')->nullable()->comment('已读时间');
            $table->timestamps();
            $table->softDeletes();
        });

        DB::statement("CREATE INDEX idx_messages_content_gin ON messages USING gin (content);");
//        DB::statement("CREATE INDEX messages_commodity_id_idx ON messages ((content->>'commodity_id'));");

//        Schema::table('messages', function (Blueprint $table) {
//            $table->index('content', null, 'gin');
//        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('messages');
    }
};
