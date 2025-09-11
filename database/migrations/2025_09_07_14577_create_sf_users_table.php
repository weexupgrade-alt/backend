<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sf_users', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->bigInteger('user_id');
            $table->string('transaction_id', 225);
            $table->string('company_code', 225);
            $table->string('vendor_code', 225);
            $table->string('vendor_name', 512);
            $table->string('vendor_name_inherited', 225)->nullable();
            $table->string('attention_to', 225)->nullable();
            $table->string('phone_num', 225)->nullable();
            $table->string('address1', 512)->nullable();
            $table->string('address2', 512)->nullable();
            $table->string('address3', 512)->nullable();
            $table->string('zip_code', 225)->nullable();
            $table->string('fax_num', 225)->nullable();
            $table->string('email_address', 225)->nullable();
            $table->string('country', 225)->default('中国');
            $table->string('province', 225)->nullable();
            $table->string('city', 225)->nullable();
            $table->string('area', 225)->nullable();
            $table->string('active', 225)->default('N');
            $table->string('user_def1', 512)->nullable();
            $table->string('user_def2', 512)->nullable();
            $table->string('user_def3', 512)->nullable();
            $table->string('user_def4', 512)->nullable();
            $table->string('user_def5', 512)->nullable();
            $table->string('user_def6', 512)->nullable();
            $table->string('user_def7', 512)->nullable();
            $table->string('user_def8', 512)->nullable();

            $table->timestamp('created_at', 0)->nullable();
            $table->timestamp('updated_at', 0)->nullable();
            $table->softDeletes('deleted_at', 0);

            $table->index('user_id', 'sf_users_user_id');
            $table->index('transaction_id', 'sf_users_transaction_id');
            $table->index('company_code', 'sf_users_company_code');
            $table->index('vendor_code', 'sf_users_vendor_code');
            $table->index('active', 'sf_users_active');
        });

        // PostgreSQL column comments
        DB::statement("COMMENT ON COLUMN sf_users.id IS '主键';");
        DB::statement("COMMENT ON COLUMN sf_users.user_id IS '所属至美通用户ID';");
        DB::statement("COMMENT ON COLUMN sf_users.transaction_id IS '事务ID，去重用';");
        DB::statement("COMMENT ON COLUMN sf_users.company_code IS '货主编码';");
        DB::statement("COMMENT ON COLUMN sf_users.vendor_code IS '供应商编码（不重复）';");
        DB::statement("COMMENT ON COLUMN sf_users.vendor_name IS '供应商名称';");
        DB::statement("COMMENT ON COLUMN sf_users.vendor_name_inherited IS '是否继承的供应商';");
        DB::statement("COMMENT ON COLUMN sf_users.attention_to IS '联系人';");
        DB::statement("COMMENT ON COLUMN sf_users.phone_num IS '电话';");
        DB::statement("COMMENT ON COLUMN sf_users.address1 IS '地址1';");
        DB::statement("COMMENT ON COLUMN sf_users.address2 IS '地址2';");
        DB::statement("COMMENT ON COLUMN sf_users.address3 IS '地址3';");
        DB::statement("COMMENT ON COLUMN sf_users.zip_code IS '邮编';");
        DB::statement("COMMENT ON COLUMN sf_users.fax_num IS '传真';");
        DB::statement("COMMENT ON COLUMN sf_users.email_address IS '邮件地址';");
        DB::statement("COMMENT ON COLUMN sf_users.country IS '国家';");
        DB::statement("COMMENT ON COLUMN sf_users.province IS '省份';");
        DB::statement("COMMENT ON COLUMN sf_users.city IS '城市';");
        DB::statement("COMMENT ON COLUMN sf_users.area IS '区/县';");
        DB::statement("COMMENT ON COLUMN sf_users.active IS '是否有效';");
        DB::statement("COMMENT ON COLUMN sf_users.user_def1 IS '预留字段1';");
        DB::statement("COMMENT ON COLUMN sf_users.user_def2 IS '预留字段2';");
        DB::statement("COMMENT ON COLUMN sf_users.user_def3 IS '预留字段3';");
        DB::statement("COMMENT ON COLUMN sf_users.user_def4 IS '预留字段4';");
        DB::statement("COMMENT ON COLUMN sf_users.user_def5 IS '预留字段5';");
        DB::statement("COMMENT ON COLUMN sf_users.user_def6 IS '预留字段6';");
        DB::statement("COMMENT ON COLUMN sf_users.user_def7 IS '预留字段7';");
        DB::statement("COMMENT ON COLUMN sf_users.user_def8 IS '预留字段8';");
    }

    public function down(): void
    {
        Schema::dropIfExists('sf_users');
    }
};
