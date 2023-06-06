<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateAdminUserPermissionsTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('admin_user_permissions', function (Blueprint $table) {
            $table->id();
            $table->bigInteger('admin_user_id')->unsigned()->nullable()->index();
            $table->bigInteger('warehouse_id')->unsigned()->nullable()->index();
            $table->string('group')->nullable()->index();
            $table->string('permission')->nullable();
            $table->string('admin_attributes')->nullable();
            $table->string('attributes')->nullable();
            $table->string('effect')->default('allow')->nullable();
            $table->boolean('ismenu')->default(false);
            $table->unsignedBigInteger('_lft')->default(0);
            $table->unsignedBigInteger('_rgt')->default(0);
            $table->unsignedBigInteger('parent_id')->nullable();
            $table->timestamps();

            $table->index([
                'admin_user_id',
                'warehouse_id',
                'group',
                '_lft',
                '_rgt',
                'parent_id'
            ]);
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('admin_user_permissions');
    }
}
