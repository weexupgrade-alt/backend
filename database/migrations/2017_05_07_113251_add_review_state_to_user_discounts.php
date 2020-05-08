<?php

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

class AddReviewStateToUserDiscounts extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('users', function (Blueprint $table) {
            $table->json('discounts')->nullable();
            $table->json('in_review_discounts')->nullable();
            $table->string('discounts_review_state')->default('unsubmit');

            $table->integer('discounts_submitter_id')->nullable();
            $table->timestamp('discounts_submit_at')->nullable();
            $table->integer('discounts_reviewer_id')->nullable();
            $table->timestamp('discounts_review_at')->nullable();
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
            $table->dropColumn('discounts');
            $table->dropColumn('in_review_discounts');
            $table->dropColumn('discounts_review_state');
            $table->dropColumn('discounts_submitter_id');
            $table->dropColumn('discounts_submit_at');
            $table->dropColumn('discounts_reviewer_id');
            $table->dropColumn('discounts_review_at');

        });
    }
}
