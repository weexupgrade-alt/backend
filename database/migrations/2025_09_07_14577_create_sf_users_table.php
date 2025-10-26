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
            $table->string('transaction_id', 255)->comment('事务ID，去重用');
            $table->string('company_code', 255)->comment('货主编码');
            $table->string('vendor_code', 255)->comment('供应商编码（不重复）');
            $table->string('vendor_name', 512)->comment('供应商名称');
            $table->string('vendor_name_inherited', 255)->nullable()->comment('是否继承的供应商');
            $table->string('attention_to', 255)->nullable()->comment('联系人');
            $table->string('phone_num', 255)->nullable()->comment('电话');
            $table->string('address1', 512)->nullable()->comment('地址1');
            $table->string('address2', 512)->nullable()->comment('地址2');
            $table->string('address3', 512)->nullable()->comment('地址3');
            $table->string('zip_code', 255)->nullable()->comment('邮编');
            $table->string('fax_num', 255)->nullable()->comment('传真');
            $table->string('email_address', 255)->nullable()->comment('邮件地址');
            $table->string('country', 255)->default('中国')->comment('国家');
            $table->string('province', 255)->nullable()->comment('省份');
            $table->string('city', 255)->nullable()->comment('城市');
            $table->string('area', 255)->nullable()->comment('区/县');
            $table->string('active', 255)->default('N')->comment('是否有效');
            $table->string('user_def1', 512)->nullable()->comment('预留字段1');
            $table->string('user_def2', 512)->nullable()->comment('预留字段2');
            $table->string('user_def3', 512)->nullable()->comment('预留字段3');
            $table->string('user_def4', 512)->nullable()->comment('预留字段4');
            $table->string('user_def5', 512)->nullable()->comment('预留字段5');
            $table->string('user_def6', 512)->nullable()->comment('预留字段6');
            $table->string('user_def7', 512)->nullable()->comment('预留字段7');
            $table->string('user_def8', 512)->nullable()->comment('预留字段8');
            $table->timestamps();
            $table->softDeletes();
        });

        // 添加索引
        Schema::table('sf_users', function (Blueprint $table) {
            $table->index('user_id', 'sf_users_user_id');
            $table->index('transaction_id', 'sf_users_transaction_id');
            $table->index('company_code', 'sf_users_company_code');
            $table->index('vendor_code', 'sf_users_vendor_code');
            $table->index('active', 'sf_users_active');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sf_users');
    }
}
