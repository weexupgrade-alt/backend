<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddVendorReviewStateToUser extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('vendors_review_state')->nullable()->comment('渠道审核状态');
            $table->string('vendors_reviewer_id')->nullable()->comment('渠道审核管理员');
            $table->string('vendors_submitter_id')->nullable()->comment('渠道提交管理员');
            $table->string('vendors_review_at')->nullable()->comment('渠道提交时间');
            $table->string('vendors_submit_at')->nullable()->comment('渠道审核时间');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('vendors_review_state');
            $table->dropColumn('vendors_reviewer_id');
            $table->dropColumn('vendors_submitter_id');
            $table->dropColumn('vendors_review_at');
            $table->dropColumn('vendors_submit_at');
        });
    }
}
