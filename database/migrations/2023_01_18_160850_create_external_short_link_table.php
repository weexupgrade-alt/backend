<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateExternalShortLinkTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('external_short_links', function (Blueprint $table) {
            $table->id();
            $table->string('code')->index();
            $table->string('redirect_to')->comment('重定向到');
            $table->string('linkable_id')->comment('关联对象ID');
            $table->string('linkable_type')->comment('关联对象表');
            $table->boolean('valid')->index()->default(true)->comment('是否有效');
            $table->timestampTz('valid_before')->nullable()->commnet('过期时间');
            $table->timestampsTz();
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('external_short_links');
    }
}
