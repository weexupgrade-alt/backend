<?php

namespace App\Migrations;

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddColumnsAndIndexesToBackendTaskTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('backend_task', function (Blueprint $table) {
            $table->smallInteger('is_read')->default(0);
            $table->string('download_url', 512)->nullable();
            $table->index('is_read');
            $table->index('download_url');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('backend_task', function (Blueprint $table) {
            $table->dropIndex('is_read');
            $table->dropIndex('download_url');
            $table->dropColumn('is_read');
            $table->dropColumn('download_url');
        });
    }
}
