<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateBackendTaskTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('backend_task', function (Blueprint $table) {
            $table->bigInteger('id')->unsigned()->primary();
            $table->string('type', 64);
            $table->smallInteger('status');
            $table->string('user_type');
            $table->bigInteger('user_id')->unsigned()->nullable();
            $table->integer('progress_total', false, true);
            $table->integer('progress_current', false, true)->default(0);
            $table->integer('succeed_num', false, true)->default(0);
            $table->jsonb('failed_ids')->nullable();
            $table->jsonb('targets');
            $table->jsonb('params')->nullable();
            $table->smallInteger('is_read')->default(0);
            $table->string('download_url', 512)->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('ended_at')->nullable();
            $table->softDeletes();
            $table->timestamps();
            $table->index('type');
            $table->index('status');
            $table->index('created_at');
            $table->index('started_at');
            $table->index('ended_at');
            $table->index('is_read');
            $table->index(['user_id', 'user_type']);
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('backend_task');
    }
}
