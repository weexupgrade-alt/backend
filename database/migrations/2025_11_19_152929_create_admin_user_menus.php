<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateAdminUserMenus extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('admin_user_menus', function (Blueprint $table) {
            $table->unsignedBigInteger('id')->primary()->comment('主键ID');
            $table->unsignedBigInteger('admin_user_id')->comment('管理员ID');
            $table->unsignedBigInteger('warehouse_id')->comment('仓库ID');
            $table->json('menu_keys')->default('[]')->comment('菜单 key 列表');
            $table->index(['admin_user_id', 'warehouse_id']);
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
        Schema::dropIfExists('admin_user_menus');
    }
}
