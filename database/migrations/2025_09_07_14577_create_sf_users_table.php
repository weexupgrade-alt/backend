<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateSfUsersTable extends Migration
{
    public function up(): void
    {
        Schema::create('sf_users', function (Blueprint $table) {
            $table->bigIncrements('id')->comment('主键');
            $table->bigInteger('user_id')->comment('所属至美通用户ID');
            $table->string('company_code', 255)->comment('货主编码');
            $table->string('warehouse_code', 255)->comment('仓库编码');
            $table->timestamps();
            $table->softDeletes();
        });

        // 添加索引
        Schema::table('sf_users', function (Blueprint $table) {
            $table->index('user_id', 'sf_users_user_id');
            $table->index('company_code', 'sf_users_company_code');
            $table->index('warehouse_code', 'sf_users_warehouse_code');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sf_users');
    }
}
