<?php

//@codingStandardsIgnoreStart
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateFinancialTransactionsTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('financial_transactions', function (Blueprint $table) {
            $table->id();
            $table->string('transactionId')->unique()->comment('业务编号');
            $table->string('type')->index()->comment('业务类型');
            $table->string('refund_type')->nullable()->comment('返款类型');
            $table->string('state')->default('draft')->index()->comment('状态');
            $table->string('statementId')->nullable()->comment('流水编号');
            $table->text('remark')->nullable()->comment('备注');
            $table->unsignedBigInteger('admin_id')->index()->comment('管理员ID');
            $table->unsignedBigInteger('user_id')->index()->comment('用户ID');
            $table->string('currency', 5)->default('USD')->comment('币种');
            $table->decimal('amount', 10, 2)->comment('总金额');
            $table->string('review_state')->nullable()->comment('审核状态');
            $table->jsonb('reviewer_roles')->nullable()->comment('允许审核的角色');
            $table->jsonb('reviewer_users')->nullable()->comment('允许审核的用户列表');
            $table->unsignedBigInteger('review_admin_id')->nullable()->comment('实际审核人');
            $table->text('review_reason')->nullable()->comment('审核原因');
            $table->dateTime('reviewed_at')->nullable()->comment('审核时间');
            $table->dateTime('charged_at')->nullable()->comment('扣款时间(虚拟充值)');
            $table->jsonb('statements')->nullable()->comment('流水列表(返款)');
            $table->jsonb('charge_items')->nullable()->comment('费用明目(额外扣费)');
            $table->jsonb('attachments')->nullable()->comment('附件');
            $table->jsonb('images')->nullable()->comment('图片');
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
        Schema::dropIfExists('financial_transactions');
    }
}
