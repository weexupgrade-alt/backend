<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddPermissionsAndStateAndRemoveRoleIdOnUserEmployees extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('user_employees', function (Blueprint $table) {
            $table->jsonb('permissions')->default('[]');
            $table->boolean('status')->default(false);

            $table->dropForeign('user_employees_role_id_foreign');
            $table->dropIndex('user_employees_role_id_index');
            $table->dropColumn('role_id');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('user_employees', function (Blueprint $table) {

            $table->unsignedInteger('role_id')->nullable()->index();
            $table->foreign('role_id')->references('id')->on('user_employee_roles');

            $table->dropColumn([
                'permissions',
                'status'
            ]);
        });
    }
}
