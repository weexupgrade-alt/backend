<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Lauthz\Facades\Enforcer;

class AddDefaultRuleToRules extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        // 插入一条鉴权策略，避免策略表为空时程序报错
        Enforcer::addPermissionForUser(
            'r_test',
            '0',
            'test',
            'r.admin_rule.password_verify == 1',
            'allow'
        );
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('rules', function (Blueprint $table) {
            //
        });
    }
}
